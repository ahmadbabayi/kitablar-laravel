<?php

declare(strict_types=1);

namespace App\Services\Telegram;

/**
 * Outcome of a manual "Send to Telegram" run.
 *
 * The class never carries the bot token, a signed URL or a private storage
 * path, so it is safe to show an administrator and to summarise in the audit
 * log. Step labels are the user-facing cover, document names and the details
 * message.
 */
final class TelegramSendResult
{
    /**
     * @param  list<string>  $succeeded
     * @param  list<string>  $missingFiles
     */
    private function __construct(
        private readonly bool $sent,
        private readonly array $succeeded,
        private readonly ?string $failedStep,
        private readonly ?string $error,
        private readonly array $missingFiles,
    ) {
    }

    /**
     * Every step of the sequence completed.
     *
     * @param  list<string>  $succeeded
     */
    public static function sent(array $succeeded): self
    {
        return new self(true, $succeeded, null, null, []);
    }

    /**
     * The send never started because of a preflight or configuration problem.
     *
     * @param  list<string>  $missingFiles
     */
    public static function blocked(string $error, array $missingFiles = []): self
    {
        return new self(false, [], null, $error, $missingFiles);
    }

    /**
     * The send started and then stopped part way through. Callers must warn
     * that earlier steps may already be visible in the channel.
     *
     * @param  list<string>  $succeeded
     */
    public static function stopped(array $succeeded, string $failedStep, string $error): self
    {
        return new self(false, $succeeded, $failedStep, $error, []);
    }

    public function isSent(): bool
    {
        return $this->sent;
    }

    public function failedStep(): ?string
    {
        return $this->failedStep;
    }

    /**
     * @return list<string>
     */
    public function succeeded(): array
    {
        return $this->succeeded;
    }

    /**
     * @return list<string>
     */
    public function missingFiles(): array
    {
        return $this->missingFiles;
    }

    public function summary(string $title, ?string $channel): string
    {
        $destination = ($channel !== null && $channel !== '') ? $channel : 'the configured channel';
        $quotedTitle = '“'.$title.'”';

        if ($this->sent) {
            return 'Sent '.$quotedTitle.' to '.$destination.' ('.implode(', ', $this->succeeded).').';
        }

        if ($this->failedStep !== null) {
            $completed = $this->succeeded === [] ? 'no steps' : implode(', ', $this->succeeded);

            return 'Telegram stopped during '.$quotedTitle.' to '.$destination
                .'. Completed: '.$completed
                .'. Stopped at '.$this->failedStep.': '.($this->error ?? 'unknown error')
                .' Earlier posts may already be visible in the channel, and the sequence was not restarted.'
                .' Check the channel before trying again.';
        }

        return 'Telegram send cancelled for '.$quotedTitle.'. '.($this->error ?? 'The request could not be prepared.').' Nothing was sent.';
    }
}
