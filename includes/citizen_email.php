<?php

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

// Vérification des adresses email des citoyens par un code envoyé par email.
// Désactivée en attendant la validation du projet : contributions et votes sont
// enregistrés directement. Pour l'activer : configurer le SMTP (config/mail.local.php)
// puis passer cette constante à true.
const VERIFICATION_EMAIL_CITOYEN = false;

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
        $mail->Subject = 'Code de vérification de votre adresse email';
        $mail->isHTML(false);
        $mail->Body = "Votre code de vérification est : {$code}\n\n"
            . "Il expire dans 10 minutes. Si vous n'avez pas demandé ce code, ignorez ce message.";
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
