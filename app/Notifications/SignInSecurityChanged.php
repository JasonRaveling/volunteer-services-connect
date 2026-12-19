<?php

namespace App\Notifications;

use App\Models\Setting;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Security notice: "your two-factor sign-in changed" (T-011 §7). Short and
 * plain so it reads well as text-only email too.
 */
class SignInSecurityChanged extends Notification
{
    /** event => [subject, sentence fragment used in the body] */
    public const EVENTS = [
        'enabled' => ['Two-factor sign-in turned on', 'Two-factor sign-in was turned on'],
        'disabled' => ['Two-factor sign-in turned off', 'Two-factor sign-in was turned off'],
        'reset' => ['Two-factor sign-in reset by an administrator', 'An administrator reset two-factor sign-in'],
        'recovery_code_used' => ['A recovery code was used', 'A recovery code was used to sign in to'],
        'key_added' => ['Security key added', 'A security key was added'],
        'key_removed' => ['Security key removed', 'A security key was removed'],
        'app_added' => ['Authenticator app added', 'An authenticator app was added'],
        'app_removed' => ['Authenticator app removed', 'The authenticator app was removed'],
    ];

    public function __construct(public string $event)
    {
        if (! array_key_exists($event, self::EVENTS)) {
            throw new \InvalidArgumentException("Unknown sign-in security event [{$event}].");
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $what] = self::EVENTS[$this->event];
        $tool = (string) config('ivs.tool_name');
        $timezone = Setting::get('timezone', config('ivs.default_settings.timezone'));
        $when = now()->timezone($timezone)->format('j M Y, g:i a T');
        $account = $this->event === 'recovery_code_used' ? "your {$tool} account" : "for your {$tool} account";

        $lines = $this->event === 'reset'
            ? [
                "{$what} {$account} on {$when}.",
                'You can now sign in with just your password. You can set it up again from your profile.',
                'If you weren\'t expecting this, contact an administrator.',
            ]
            : [
                "{$what} {$account} on {$when}.",
                'If this wasn\'t you, contact an administrator straight away.',
            ];

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting("Hi {$notifiable->name},")
            ->salutation("— {$tool}");
        foreach ($lines as $line) {
            $message->line($line);
        }

        // Own plain templates, not Laravel's Markdown layout: that adds an APP_NAME header,
        // a copyright footer and a "#" in the text part. One name (the tool-name setting).
        return $message->view(
            ['html' => 'notifications.sign-in-security', 'text' => 'notifications.sign-in-security-text'],
            ['greeting' => "Hi {$notifiable->name},", 'lines' => $lines, 'tool' => $tool],
        );
    }
}
