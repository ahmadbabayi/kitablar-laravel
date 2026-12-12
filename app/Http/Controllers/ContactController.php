<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    private const MAX_MESSAGE_LENGTH = 5000;

    public function show(): View
    {
        return view('contact.show', [
            'details' => array_filter([
                'address' => config('contact.address'),
                'email' => config('contact.email'),
                'phone' => config('contact.phone'),
            ], fn ($value) => is_string($value) && trim($value) !== ''),
            'maxMessageLength' => self::MAX_MESSAGE_LENGTH,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'sender_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'body' => ['required', 'string', 'max:'.self::MAX_MESSAGE_LENGTH],
        ]);

        ContactMessage::query()->create([
            'sender_name' => $validated['sender_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'body' => $validated['body'],
            'status' => 'unread',
        ]);

        return redirect()
            ->route('contact.show')
            ->with('contact_status', 'Thank you. Your message has been received.');
    }
}
