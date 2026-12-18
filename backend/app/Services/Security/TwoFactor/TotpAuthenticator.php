<?php

namespace App\Services\Security\TwoFactor;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/**
 * Codes à usage unique basés sur le temps (RFC 6238) : 6 chiffres, pas de 30 secondes, un pas de
 * tolérance avant et après (décalage d'horloge du téléphone). Adaptateur de pragmarx/google2fa.
 */
class TotpAuthenticator
{
    /** Pas acceptés de part et d'autre du pas courant. */
    private const WINDOW = 1;

    public function __construct(private readonly Google2FA $google2fa) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** Adresse otpauth:// lue par l'application d'authentification (nom du site, e-mail du compte). */
    public function provisioningUri(string $issuer, string $account, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl($issuer, $account, $secret);
    }

    /** QR code de cette adresse, en SVG. */
    public function qrCodeSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }

    /**
     * Pas de temps du code s'il est valable et plus récent que $lastStep (un code déjà utilisé ne
     * sert pas deux fois), sinon null.
     */
    public function verify(string $secret, string $code, ?int $lastStep): ?int
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }
        // Avec un pas précédent (0 à défaut), la bibliothèque renvoie le pas trouvé et non un booléen.
        $step = $this->google2fa->verifyKeyNewer($secret, $code, $lastStep ?? 0, self::WINDOW);

        return is_int($step) ? $step : null;
    }
}
