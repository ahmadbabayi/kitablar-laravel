<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ContactController extends Controller
{
    private const MAX_MESSAGE_LENGTH = 5000;

    /**
     * Session key that holds the pending contact-form CAPTCHA challenge.
     */
    public const CAPTCHA_SESSION_KEY = 'contact_captcha';

    /**
     * How long a CAPTCHA challenge stays valid, in seconds.
     */
    private const CAPTCHA_TTL_SECONDS = 300;

    /**
     * Number of digits in a CAPTCHA code.
     */
    private const CAPTCHA_LENGTH = 5;

    /**
     * Pixel size of the generated CAPTCHA image.
     */
    private const CAPTCHA_WIDTH = 160;

    private const CAPTCHA_HEIGHT = 56;

    /**
     * Name of the hidden anti-spam field. Real visitors never fill it.
     */
    private const HONEYPOT_FIELD = 'website';

    public function show(): View
    {
        $guest = auth()->guest();

        $data = [
            'details' => array_filter([
                'address' => config('contact.address'),
                'email' => config('contact.email'),
                'phone' => config('contact.phone'),
            ], fn ($value) => is_string($value) && trim($value) !== ''),
            'maxMessageLength' => self::MAX_MESSAGE_LENGTH,
            'captchaRequired' => $guest,
        ];

        // Guests get a challenge; signed-in members are never asked for one.
        if ($guest) {
            $challenge = $this->ensureChallenge();

            // The nonce only busts caches between challenges; it is not the
            // code, so it is safe to place in the URL.
            $data['captchaUrl'] = route('contact.captcha', ['v' => $challenge['nonce']]);
        }

        return view('contact.show', $data);
    }

    /**
     * Render the current challenge as a PNG. Reading the image must never
     * issue a new challenge, so this only draws whatever the session holds.
     */
    public function captcha(): Response
    {
        $challenge = session()->get(self::CAPTCHA_SESSION_KEY);

        $code = (is_array($challenge) && is_string($challenge['code'] ?? null))
            ? $challenge['code']
            : str_repeat('-', self::CAPTCHA_LENGTH);

        return response($this->captchaPng($code))
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Issue a fresh challenge for guests without saving or sending anything.
     *
     * The reload control is a submit button on the contact form that points
     * here with formnovalidate, so the entered contact fields are posted along
     * and can be re-flashed to stay visible; the CAPTCHA answer is dropped.
     */
    public function reloadCaptcha(Request $request): RedirectResponse
    {
        if (auth()->guest()) {
            // Discard the current code so the next image is genuinely new.
            session()->forget(self::CAPTCHA_SESSION_KEY);
            $this->issueChallenge();
        }

        return redirect()
            ->route('contact.show')
            ->withInput($request->except([
                'captcha_answer',
                '_token',
                self::HONEYPOT_FIELD,
            ]));
    }

    public function store(Request $request): RedirectResponse
    {
        // A filled honeypot means a bot. Pretend everything worked without
        // persisting or sending anything, so the bot cannot tell it was caught.
        if ($this->honeypotFilled($request)) {
            return $this->confirmation();
        }

        $guest = auth()->guest();

        $rules = [
            'sender_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'body' => ['required', 'string', 'max:'.self::MAX_MESSAGE_LENGTH],
        ];

        if ($guest) {
            $rules['captcha_answer'] = ['required', 'string'];
        }

        $validated = $request->validate($rules);

        if ($guest) {
            $this->verifyCaptcha($validated['captcha_answer'] ?? null);
        }

        ContactMessage::query()->create([
            'sender_name' => $validated['sender_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'body' => $validated['body'],
            'status' => 'unread',
        ]);

        return $this->confirmation();
    }

    /**
     * Return the pending challenge, issuing a fresh one only when none exists
     * or the previous one has expired.
     *
     * @return array{code: string, nonce: string, expires_at: int}
     */
    private function ensureChallenge(): array
    {
        $challenge = session()->get(self::CAPTCHA_SESSION_KEY);

        if ($this->challengeValid($challenge)) {
            return $challenge;
        }

        return $this->issueChallenge();
    }

    /**
     * Create a new short-lived code and remember it server-side. The code never
     * leaves the session.
     *
     * @return array{code: string, nonce: string, expires_at: int}
     */
    private function issueChallenge(): array
    {
        $challenge = [
            'code' => str_pad((string) random_int(0, 99999), self::CAPTCHA_LENGTH, '0', STR_PAD_LEFT),
            'nonce' => bin2hex(random_bytes(8)),
            'expires_at' => now()->getTimestamp() + self::CAPTCHA_TTL_SECONDS,
        ];

        session()->put(self::CAPTCHA_SESSION_KEY, $challenge);

        return $challenge;
    }

    /**
     * Consume the pending challenge and confirm the provided answer. The
     * challenge is removed on every attempt so it cannot be reused.
     */
    private function verifyCaptcha(?string $answer): void
    {
        $challenge = session()->pull(self::CAPTCHA_SESSION_KEY);

        if (! $this->challengeValid($challenge)) {
            throw ValidationException::withMessages([
                'captcha_answer' => 'The verification code expired. Please enter the new code.',
            ]);
        }

        if (! $this->captchaMatches((string) $answer, (string) $challenge['code'])) {
            throw ValidationException::withMessages([
                'captcha_answer' => 'The verification code is incorrect.',
            ]);
        }
    }

    /**
     * @param  mixed  $challenge
     */
    private function challengeValid($challenge): bool
    {
        return is_array($challenge)
            && is_string($challenge['code'] ?? null)
            && (int) ($challenge['expires_at'] ?? 0) > now()->getTimestamp();
    }

    private function captchaMatches(string $value, string $code): bool
    {
        $normalized = $this->normalizeDigits(trim($value));

        return preg_match('/^\d+$/', $normalized) === 1 && $normalized === $code;
    }

    /**
     * Translate Persian (Extended Arabic-Indic) and Arabic-Indic digits to
     * ASCII so the same code is accepted in any of the three scripts.
     */
    private function normalizeDigits(string $value): string
    {
        $map = [];

        foreach (range(0, 9) as $digit) {
            $map[mb_chr(0x06F0 + $digit, 'UTF-8')] = (string) $digit;
            $map[mb_chr(0x0660 + $digit, 'UTF-8')] = (string) $digit;
        }

        return strtr($value, $map);
    }

    /**
     * Draw the code into a small PNG. Requires the GD extension; when it is
     * missing we fail loudly instead of falling back to a text CAPTCHA.
     */
    private function captchaPng(string $code): string
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException(
                'The GD extension is required to render the contact CAPTCHA image. '
                .'Enable ext-gd (or ext-imagick with a PNG adapter) and try again.'
            );
        }

        $width = self::CAPTCHA_WIDTH;
        $height = self::CAPTCHA_HEIGHT;

        $image = imagecreatetruecolor($width, $height);

        $background = imagecolorallocate(
            $image,
            random_int(235, 250),
            random_int(235, 250),
            random_int(235, 250)
        );
        imagefilledrectangle($image, 0, 0, $width, $height, $background);

        // A few faint lines make automated reading harder without hurting humans.
        for ($i = 0; $i < 6; $i++) {
            $ink = imagecolorallocate(
                $image,
                random_int(160, 215),
                random_int(160, 215),
                random_int(160, 215)
            );
            imageline(
                $image,
                random_int(0, $width),
                random_int(0, $height),
                random_int(0, $width),
                random_int(0, $height),
                $ink
            );
        }

        $characters = str_split($code);
        $slot = intdiv($width - 24, max(count($characters), 1));

        foreach ($characters as $index => $character) {
            $ink = imagecolorallocate(
                $image,
                random_int(0, 90),
                random_int(0, 90),
                random_int(0, 90)
            );

            $x = 12 + ($index * $slot) + random_int(0, 4);
            $y = random_int(14, 30);

            imagestring($image, 5, $x, $y, $character, $ink);
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    private function honeypotFilled(Request $request): bool
    {
        return trim((string) $request->input(self::HONEYPOT_FIELD, '')) !== '';
    }

    private function confirmation(): RedirectResponse
    {
        return redirect()
            ->route('contact.show')
            ->with('contact_status', 'Thank you. Your message has been received.');
    }
}
