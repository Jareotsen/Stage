<?php

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

// Vérification des adresses email des citoyens par un code envoyé par email.
// Désactivée en attendant la validation du projet : contributions et votes sont
// enregistrés directement. Pour l'activer : configurer le SMTP (config/mail.local.php)
// puis passer cette constante à true.
const VERIFICATION_EMAIL_CITOYEN = true;

// Configuration SMTP : config/mail.local.php (non versionné, voir config/mail.local.example.php).
// Les variables d'environnement MRRI_SMTP_* sont prioritaires (utile en production).
function configuration_smtp(): array
{
    $fichier = dirname(__DIR__) . '/config/mail.local.php';
    $config = is_file($fichier) ? require $fichier : [];
    if (!is_array($config)) {
        $config = [];
    }

    $variables = [
        'host'       => 'MRRI_SMTP_HOST',
        'port'       => 'MRRI_SMTP_PORT',
        'username'   => 'MRRI_SMTP_USERNAME',
        'password'   => 'MRRI_SMTP_PASSWORD',
        'from'       => 'MRRI_SMTP_FROM',
        'from_name'  => 'MRRI_SMTP_FROM_NAME',
        'encryption' => 'MRRI_SMTP_ENCRYPTION',
    ];
    foreach ($variables as $cle => $variable) {
        $valeur = getenv($variable);
        if ($valeur !== false && $valeur !== '') {
            $config[$cle] = $valeur;
        }
    }

    return [
        'host'       => trim((string) ($config['host'] ?? '')),
        'port'       => (int) ($config['port'] ?? 587),
        'username'   => (string) ($config['username'] ?? ''),
        'password'   => (string) ($config['password'] ?? ''),
        'from'       => trim((string) ($config['from'] ?? '')),
        'from_name'  => (string) ($config['from_name'] ?? 'Consultations citoyennes MRRI'),
        // tls (STARTTLS, port 587), ssl (port 465) ou none (serveur de test local uniquement)
        'encryption' => strtolower((string) ($config['encryption'] ?? 'tls')),
    ];
}

function envoyer_code_citoyen(string $adresse, string $code): void
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Les dépendances de messagerie ne sont pas installées.');
    }
    require_once $autoload;

    $config = configuration_smtp();
    $avecAuthentification = $config['username'] !== '';

    if ($config['host'] === ''
        || $config['from'] === ''
        || !filter_var($config['from'], FILTER_VALIDATE_EMAIL)
        || !in_array($config['encryption'], ['tls', 'ssl', 'none'], true)
        || ($avecAuthentification && $config['password'] === '')
        || $config['port'] < 1 || $config['port'] > 65535) {
        error_log('Configuration SMTP incomplète : voir config/mail.local.example.php');
        throw new RuntimeException('Le service de vérification par email est momentanément indisponible.');
    }

    // Sans chiffrement, le mot de passe circulerait en clair : réservé à un serveur local
    if ($config['encryption'] === 'none'
        && !in_array($config['host'], ['localhost', '127.0.0.1', '::1'], true)) {
        error_log('Configuration SMTP refusée : encryption "none" sur un serveur distant');
        throw new RuntimeException('Le service de vérification par email est momentanément indisponible.');
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $config['host'];
        $mail->Port = $config['port'];
        $mail->Timeout = 15;
        $mail->SMTPAuth = $avecAuthentification;
        if ($avecAuthentification) {
            $mail->Username = $config['username'];
            $mail->Password = $config['password'];
        }
        if ($config['encryption'] === 'none') {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        } else {
            $mail->SMTPSecure = $config['encryption'] === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
        }
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($config['from'], $config['from_name']);
        $mail->addAddress($adresse);
        // 1) Objet : clair, avec le nom de la plateforme
        $mail->Subject = 'Votre code de vérification – Consultations citoyennes MRRI';

        // 2) Le code est protégé avant d'être inséré dans du HTML
        $codeHtml = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        // 3) Version HTML (styles écrits directement dans les balises)
        $mail->isHTML(true);
        $mail->Body = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<body style="margin:0;padding:0;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;padding:24px 0;">
    <tr><td align="center">
      <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:8px;padding:32px;">
        <tr><td>
          <h1 style="font-size:20px;margin:0 0 16px;">Consultations citoyennes MRRI</h1>
          <p style="font-size:15px;line-height:1.5;margin:0 0 16px;">Bonjour,</p>
          <p style="font-size:15px;line-height:1.5;margin:0 0 16px;">
            Vous avez demandé à participer à une consultation citoyenne.
            Pour confirmer votre adresse email, saisissez le code ci-dessous sur la plateforme :
          </p>
          <p style="text-align:center;margin:24px 0;">
            <span style="display:inline-block;font-size:28px;font-weight:bold;letter-spacing:6px;padding:12px 24px;background:#eef2ff;border-radius:6px;">{$codeHtml}</span>
          </p>
          <p style="font-size:14px;line-height:1.5;margin:0 0 16px;">Ce code est valable <strong>10 minutes</strong>.</p>
          <p style="font-size:13px;line-height:1.5;color:#6b7280;margin:24px 0 0;">
            Si vous n'êtes pas à l'origine de cette demande, ignorez simplement ce message :
            aucune participation ne sera enregistrée.<br>
            Ne communiquez jamais ce code à une autre personne.
          </p>
        </td></tr>
      </table>
      <p style="font-size:12px;color:#9ca3af;margin:16px 0 0;">Message automatique, merci de ne pas y répondre.</p>
    </td></tr>
  </table>
</body>
</html>
HTML;

        // 4) Version texte : affichée si la messagerie ne lit pas le HTML
        $mail->AltBody = "Consultations citoyennes MRRI\n\n"
            . "Bonjour,\n\n"
            . "Pour confirmer votre adresse email, saisissez ce code sur la plateforme : {$code}\n\n"
            . "Ce code est valable 10 minutes.\n\n"
            . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n"
            . "Ne communiquez jamais ce code à une autre personne.";
        $mail->send();
    } catch (MailException $e) {
        error_log('Envoi du code de vérification citoyen : ' . $mail->ErrorInfo);
        throw new RuntimeException('Impossible d’envoyer le code de vérification. Veuillez réessayer.');
    }
}

/* =========================================================
   MÉMORISATION DE L'ADRESSE EMAIL DU CITOYEN
   Après une participation réussie, l'adresse est gardée dans un cookie signé
   (180 jours) : elle est préremplie aux visites suivantes, le citoyen peut la
   changer ou demander à l'oublier. La signature empêche de fabriquer un cookie
   au nom d'une autre adresse (et donc de voir son profil prérempli).
   ========================================================= */

const COOKIE_EMAIL_CITOYEN = 'mrri_citoyen';
const DUREE_COOKIE_EMAIL_CITOYEN = 180 * 24 * 3600;

// Clé de signature : variable d'environnement MRRI_CLE_COOKIE, sinon
// config/cle_cookie.local.php (créé automatiquement, non versionné).
function cle_cookie_citoyen(): ?string
{
    static $cle = false;
    if ($cle !== false) {
        return $cle;
    }

    $env = getenv('MRRI_CLE_COOKIE');
    if ($env !== false && strlen($env) >= 32) {
        return $cle = $env;
    }

    $fichier = dirname(__DIR__) . '/config/cle_cookie.local.php';
    if (is_file($fichier)) {
        $valeur = require $fichier;
        if (is_string($valeur) && strlen($valeur) >= 32) {
            return $cle = $valeur;
        }
    }

    $nouvelle = bin2hex(random_bytes(32));
    $contenu = "<?php\n// Clé de signature du cookie citoyen. Généré automatiquement : ne pas versionner.\nreturn '" . $nouvelle . "';\n";
    if (@file_put_contents($fichier, $contenu, LOCK_EX) === false) {
        error_log('Impossible de créer config/cle_cookie.local.php : adresse citoyenne non mémorisée.');
        return $cle = null;
    }
    return $cle = $nouvelle;
}

function options_cookie_citoyen(int $expiration): array
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    return [
        'expires' => $expiration,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function memoriser_email_citoyen(string $email): void
{
    $_SESSION['email_citoyen'] = $email;
    $cle = cle_cookie_citoyen();
    if ($cle === null || headers_sent()) {
        return;
    }
    $valeur = rtrim(strtr(base64_encode($email), '+/', '-_'), '=') . '.' . hash_hmac('sha256', $email, $cle);
    setcookie(COOKIE_EMAIL_CITOYEN, $valeur, options_cookie_citoyen(time() + DUREE_COOKIE_EMAIL_CITOYEN));
    $_COOKIE[COOKIE_EMAIL_CITOYEN] = $valeur;
}

// Adresse mémorisée (cookie signé valide, sinon session), ou '' si aucune
function email_citoyen_memorise(): string
{
    $brut = (string) ($_COOKIE[COOKIE_EMAIL_CITOYEN] ?? '');
    $cle = cle_cookie_citoyen();
    if ($brut !== '' && $cle !== null && substr_count($brut, '.') === 1) {
        [$code, $signature] = explode('.', $brut);
        $email = (string) base64_decode(strtr($code, '-_', '+/'), true);
        if ($email !== ''
            && hash_equals(hash_hmac('sha256', $email, $cle), $signature)
            && mb_strlen($email) <= 190
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return $email;
        }
    }
    return (string) ($_SESSION['email_citoyen'] ?? '');
}

function oublier_email_citoyen(): void
{
    unset($_SESSION['email_citoyen'], $_SESSION['citizen_verified_email']);
    unset($_COOKIE[COOKIE_EMAIL_CITOYEN]);
    if (!headers_sent()) {
        setcookie(COOKIE_EMAIL_CITOYEN, '', options_cookie_citoyen(time() - 3600));
    }
}
