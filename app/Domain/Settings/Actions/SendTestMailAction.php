<?php

namespace App\Domain\Settings\Actions;

use App\Domain\Settings\Mail\MailFailure;
use App\Domain\Settings\Mail\MailSettingsTestMail;
use App\Domain\Settings\Mail\SmtpSettings;
use App\Domain\Settings\Mail\TenantMailManager;
use App\Models\TenantMailSetting;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Sends one test e-mail at once (no queue, short timeout) and keeps when and how it ended on the tenant's row.
 * `$settings` null = test the server's default (.env) mail settings.
 */
class SendTestMailAction
{
    /** What last_test_key holds when the server's default settings were tested. */
    public const SERVER_DEFAULT_KEY = 'server-default';

    public function __construct(private readonly TenantMailManager $mail) {}

    public function execute(?SmtpSettings $settings, string $to): TenantMailSetting
    {
        $code = $this->attempt($settings, $to);

        $row = TenantMailSetting::current();
        $row->forceFill([
            'last_test_at' => now(),
            'last_test_ok' => $code === MailFailure::SENT,
            'last_test_code' => $code,
            'last_test_to' => $to,
            'last_test_key' => $settings?->fingerprint() ?? self::SERVER_DEFAULT_KEY,
        ])->save();

        return $row;
    }

    private function attempt(?SmtpSettings $settings, string $to): string
    {
        if ($settings === null && ! $this->mail->serverDefaultDelivers()) {
            return MailFailure::SERVER_DEFAULT_OFF;
        }

        $timeout = (float) config('mail_settings.test_timeout');

        try {
            if ($settings !== null) {
                $this->send($this->mail->forSettings($settings, $timeout), $to);
            } else {
                // The server's own mailer has no timeout of its own: PHP's default (a minute) applies to it.
                $before = ini_set('default_socket_timeout', (string) (int) $timeout);

                try {
                    $this->send($this->mail->serverDefault(), $to);
                } finally {
                    if ($before !== false) {
                        ini_set('default_socket_timeout', $before);
                    }
                }
            }

            return MailFailure::SENT;
        } catch (TransportExceptionInterface $e) {
            $reason = MailFailure::classify($e);
            // The reason only: the .env mailer's own exception can hold parts of its login in its trace.
            Log::warning('Test e-mail failed: '.($e instanceof MailFailure ? $e->getMessage() : $reason));

            return $reason;
        } catch (Throwable $e) {
            report($e);

            return MailFailure::UNKNOWN;
        }
    }

    private function send(Mailer $mailer, string $to): void
    {
        $mailer->to($to)->send((new MailSettingsTestMail)->locale(app()->getLocale()));
    }
}
