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
 * Une même erreur part au plus une fois par période (config logging.channels.alerte.period) ;
 * un envoi qui échoue est ignoré (OncePerPeriodHandler).
 */
class EmailAlertLogger
{
    public function __construct(private readonly MailFactory $mail) {}

    /**
     * @param  array{recipient?: string|null, period?: int, store?: string}  $config
     */
    public function __invoke(array $config): Logger
    {
        // Sans destinataire ni expéditeur valide, canal muet : une adresse invalide ferait
        // sinon échouer toute la pile de logs. Muet aussi avec le mailer « log » : son transport
        // écrit dans la pile de logs qui contient ce canal, et sa création bouclerait sans fin.
        $recipient = $config['recipient'] ?? null;
        $sender = config('mail.from.address');
        if (config('mail.default') === 'log'
            || ! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ! filter_var($sender, FILTER_VALIDATE_EMAIL)) {
            return new Logger('alerte', [new NullHandler]);
        }

        $email = (new Email)
            ->from(new Address((string) $sender, (string) config('mail.from.name')))
            ->to((string) $recipient)
            ->subject('['.config('app.name').'] Erreur : %message%');

        $mailer = new SymfonyMailerHandler($this->mail->mailer()->getSymfonyTransport(), $email, Level::Error);
        $mailer->setFormatter(new HtmlFormatter);

        return new Logger('alerte', [
            new OncePerPeriodHandler($mailer, $config['store'] ?? storage_path('logs/alertes-envoyees.log'), $config['period'] ?? 3600),
        ]);
    }
}
