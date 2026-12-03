<?php

namespace App\Logging;

use Illuminate\Contracts\Mail\Factory as MailFactory;
use Monolog\Formatter\HtmlFormatter;
use Monolog\Handler\NullHandler;
use Monolog\Handler\SymfonyMailerHandler;
use Monolog\Level;
use Monolog\Logger;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Canal de log « alerte » : envoie les erreurs du serveur par e-mail à l'adresse d'alerte,
 * directement par le transport du mailer (ni base ni file d'attente, qui peuvent être en panne).
 * Une même erreur part au plus une fois par période (config logging.channels.alerte.period).
 */
class EmailAlertLogger
{
    public function __construct(private readonly MailFactory $mail) {}

    /**
     * @param  array{recipient?: string|null, period?: int, store?: string}  $config
     */
    public function __invoke(array $config): Logger
    {
        $recipient = $config['recipient'] ?? null;
        if (! is_string($recipient) || $recipient === '') {
            return new Logger('alerte', [new NullHandler]);
        }

        $email = (new Email)
            ->from(new Address((string) config('mail.from.address'), (string) config('mail.from.name')))
            ->to($recipient)
            ->subject('['.config('app.name').'] Erreur : %message%');

        $mailer = new SymfonyMailerHandler($this->mail->mailer()->getSymfonyTransport(), $email, Level::Error);
        $mailer->setFormatter(new HtmlFormatter);

        return new Logger('alerte', [
            new ImmediateDeduplicationHandler($mailer, $config['store'] ?? storage_path('logs/alertes-envoyees.log'), Level::Error, $config['period'] ?? 3600),
        ]);
    }
}
