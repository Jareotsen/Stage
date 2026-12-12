<?php
/* =========================================================
   ASSISTANT IA — APPEL AU MODÈLE DE LANGAGE
   Une seule fonction publique : ia_demander($systeme, $messages)
     - $systeme  : consignes données à l'IA (son rôle, les données)
     - $messages : [['role' => 'user'|'assistant', 'content' => '...'], ...]
   Renvoie le texte de la réponse, ou lève une IaException avec un
   message lisible par l'utilisateur.

   Deux « formats » d'API sont gérés :
   - format OpenAI (/chat/completions) : Gemini, OpenAI, Ollama
   - format Anthropic (/v1/messages)   : Claude
   ========================================================= */

class IaException extends RuntimeException {}

/** Charge config/ia.local.php ; null si l'assistant n'est pas configuré. */
function ia_config(): ?array
{
    static $config = false;
    if ($config === false) {
        $chemin = __DIR__ . '/../config/ia.local.php';
        $config = is_file($chemin) ? require $chemin : null;
    }
    return is_array($config) ? $config : null;
}

/** true si un fournisseur est choisi et que sa clé a été renseignée. */
function ia_est_configuree(): bool
{
    $config = ia_config();
    if (!$config) {
        return false;
    }
    $fournisseur = $config['fournisseur'] ?? '';
    $reglages = $config[$fournisseur] ?? null;
    if (!$reglages) {
        return false;
    }
    // Ollama tourne en local : pas de clé
    return $fournisseur === 'ollama'
        || (!empty($reglages['cle']) && !str_starts_with($reglages['cle'], 'COLLER_ICI'));
}

/**
 * Limite le nombre de questions par utilisateur (mémorisé en session).
 * Renvoie false si la limite est atteinte.
 */
function ia_quota_disponible(): bool
{
    $limite = (int) (ia_config()['questions_par_10_min'] ?? 20);
    $maintenant = time();
    $historique = array_filter(
        $_SESSION['ia_horodatages'] ?? [],
        static fn($t) => $t > $maintenant - 600
    );
    if (count($historique) >= $limite) {
        $_SESSION['ia_horodatages'] = array_values($historique);
        return false;
    }
    $historique[] = $maintenant;
    $_SESSION['ia_horodatages'] = array_values($historique);
    return true;
}

function ia_demander(string $systeme, array $messages): string
{
    if (!ia_est_configuree()) {
        throw new IaException("L'assistant n'est pas encore configuré (fichier config/ia.local.php manquant ou clé absente).");
    }
    if (!function_exists('curl_init')) {
        throw new IaException("L'extension PHP cURL n'est pas activée (WAMP : clic gauche › PHP › Extensions PHP › curl).");
    }

    $config = ia_config();
    $fournisseur = $config['fournisseur'];
    $r = $config[$fournisseur];
    $maxTokens = (int) ($config['max_tokens'] ?? 1200);

    if ($fournisseur === 'anthropic') {
        $entetes = [
            'Content-Type: application/json',
            'x-api-key: ' . $r['cle'],
            'anthropic-version: 2023-06-01',
        ];
        $corps = [
            'model'      => $r['modele'],
            'max_tokens' => $maxTokens,
            'system'     => $systeme,
            'messages'   => $messages,
        ];
    } else {
        $entetes = ['Content-Type: application/json'];
        if (!empty($r['cle'])) {
            $entetes[] = 'Authorization: Bearer ' . $r['cle'];
        }
        $corps = [
            'model'    => $r['modele'],
            'messages' => array_merge([['role' => 'system', 'content' => $systeme]], $messages),
        ];
        // OpenAI attend désormais « max_completion_tokens » ; Gemini et Ollama « max_tokens »
        $corps[$fournisseur === 'openai' ? 'max_completion_tokens' : 'max_tokens'] = $maxTokens;
        // Modèles « qui réfléchissent » : réflexion courte = réponse plus rapide et moins chère
        if ($fournisseur === 'gemini' || $fournisseur === 'openai') {
            $corps['reasoning_effort'] = 'low';
        }
    }

    // Certificats SSL : WAMP n'en fournit pas par défaut. On utilise, dans l'ordre,
    // le chemin indiqué dans la config, sinon config/cacert.pem s'il existe.
    $certificats = $config['certificats_ca'] ?? null;
    if (empty($certificats)) {
        // realpath() : chemin complet sans « .. » (que cURL refuse parfois sous Windows)
        $certificats = realpath(__DIR__ . '/../config/cacert.pem') ?: null;
    }

    // Modèle principal, puis modèles de secours si le premier est saturé (erreurs 429/500/503)
    $modeles = array_values(array_unique(array_filter(
        array_merge([$r['modele']], $r['modeles_secours'] ?? [])
    )));

    foreach ($modeles as $rang => $modele) {
        $dernier = $rang === count($modeles) - 1;
        $corps['model'] = $modele;

        $curl = curl_init($r['url']);
        $options = [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => $entetes,
            CURLOPT_POSTFIELDS     => json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => (int) ($config['delai_secondes'] ?? 45),
        ];
        if (!empty($certificats)) {
            $options[CURLOPT_CAINFO] = $certificats;
        }
        curl_setopt_array($curl, $options);

        $brut = curl_exec($curl);
        $codeHttp = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $erreurReseau = curl_error($curl);
        $codeCurl = curl_errno($curl);
        curl_close($curl);

        if ($brut === false) {
            error_log("Assistant IA — erreur réseau ($modele) : " . $erreurReseau);
            // Délai dépassé : on tente le modèle suivant ; autre erreur réseau : inutile d'insister
            if ($codeCurl === CURLE_OPERATION_TIMEDOUT && !$dernier) {
                continue;
            }
            // Le détail cURL (sans la clé) aide à trouver la cause : certificat, proxy, DNS…
            throw new IaException("Impossible de joindre le service d'IA. Détail technique : " . $erreurReseau);
        }

        $reponse = json_decode($brut, true);
        if ($codeHttp === 200 && is_array($reponse)) {
            break; // succès
        }

        error_log("Assistant IA — HTTP $codeHttp ($modele) : " . mb_substr($brut, 0, 500));
        // Modèle saturé ou quota épuisé : on passe au modèle de secours suivant
        if (in_array($codeHttp, [429, 500, 503], true) && !$dernier) {
            continue;
        }
        throw new IaException(match (true) {
            $codeHttp === 401, $codeHttp === 403 => "Clé API refusée : vérifiez config/ia.local.php.",
            $codeHttp === 404 => "Modèle « $modele » introuvable : vérifiez son nom dans config/ia.local.php.",
            $codeHttp === 429 => "Quota gratuit épuisé pour le moment. Réessayez dans quelques minutes.",
            $codeHttp === 500, $codeHttp === 503 => "Le service d'IA est surchargé en ce moment (code $codeHttp). Réessayez dans quelques minutes.",
            default => "Le service d'IA a renvoyé une erreur (code $codeHttp).",
        });
    }

    $texte = $fournisseur === 'anthropic'
        ? implode('', array_column(array_filter($reponse['content'] ?? [], static fn($b) => ($b['type'] ?? '') === 'text'), 'text'))
        : ($reponse['choices'][0]['message']['content'] ?? '');

    $texte = trim((string) $texte);
    if ($texte === '') {
        throw new IaException("Le service d'IA n'a renvoyé aucune réponse.");
    }
    return $texte;
}
