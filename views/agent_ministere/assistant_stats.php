<?php
/* =========================================================
   ASSISTANT IA DES STATISTIQUES — POINT D'ACCÈS AJAX
   Reçoit (POST, JSON) : { question, historique, csrf_token }
   Renvoie (JSON)      : { reponse } ou { erreur }
   Appelé par publique/js/assistant.js depuis statistiques.php.
   ========================================================= */
require_once '../../includes/auth.php';
require_once '../../includes/csrf.php';
require_once '../../config/database.php';
require_once '../../includes/audit.php';
require_once '../../includes/assistant_ia.php';
require_once '../../includes/stats_resume.php';

header('Content-Type: application/json; charset=utf-8');
// Si le modèle principal est saturé, plusieurs modèles peuvent être essayés à la suite :
// on laisse au script plus de temps que la limite par défaut de PHP.
set_time_limit(200);

function repondre_json(array $donnees, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Requête AJAX : pas de redirection vers la connexion, une erreur JSON à la place
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'agent_ministere' || !empty($_SESSION['doit_changer_mdp'])) {
    repondre_json(['erreur' => 'Session expirée ou accès non autorisé. Rechargez la page.'], 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre_json(['erreur' => 'Méthode non autorisée.'], 405);
}

$entree = json_decode(file_get_contents('php://input'), true);
if (!is_array($entree) || !verifier_token_csrf($entree['csrf_token'] ?? null)) {
    repondre_json(['erreur' => 'Jeton de sécurité invalide. Rechargez la page.'], 400);
}

$question = trim((string) ($entree['question'] ?? ''));
if ($question === '' || mb_strlen($question) > 1000) {
    repondre_json(['erreur' => 'La question doit contenir entre 1 et 1000 caractères.'], 422);
}

// Historique de la conversation : 6 derniers messages, rôles et tailles contrôlés
$historique = [];
foreach (array_slice(is_array($entree['historique'] ?? null) ? $entree['historique'] : [], -6) as $m) {
    $role = $m['role'] ?? '';
    $contenu = trim((string) ($m['content'] ?? ''));
    if (in_array($role, ['user', 'assistant'], true) && $contenu !== '') {
        $historique[] = ['role' => $role, 'content' => mb_substr($contenu, 0, 4000)];
    }
}
// Les API exigent que la conversation commence par l'utilisateur
while ($historique && $historique[0]['role'] !== 'user') {
    array_shift($historique);
}
$messages = array_merge($historique, [['role' => 'user', 'content' => $question]]);

if (!ia_quota_disponible()) {
    repondre_json(['erreur' => 'Trop de questions en peu de temps. Patientez quelques minutes.'], 429);
}

/* ---------- Consignes données à l'IA ---------- */
$resume = construire_resume_statistiques($db);
$systeme = <<<TXT
Tu es l'assistant d'analyse statistique de la plateforme de consultation citoyenne du
Ministère des Réformes et des Relations avec les Institutions (MRRI, Gabon).
Tu aides les agents du ministère à comprendre la participation aux consultations.

Règles :
- Réponds en français, de façon claire et concise, comme un analyste s'adressant à un agent de l'administration.
- Appuie-toi UNIQUEMENT sur les données JSON ci-dessous. N'invente jamais un chiffre.
  Si les données ne permettent pas de répondre, dis-le et indique ce qu'il faudrait collecter.
- Cite les chiffres utiles et calcule les pourcentages quand c'est pertinent (arrondis à l'unité).
- Signale quand un effectif est trop faible (moins de 20 personnes) pour tirer une conclusion fiable.
- « en_attente » = contributions pas encore modérées ; « validees » = publiées ; « rejetees » = refusées.
- Le profil des participants ne couvre que les citoyens ayant rempli le formulaire démographique.
- Tu peux proposer des pistes d'action (relances, publics à mieux toucher), présentées comme des suggestions.
- Refuse poliment les demandes sans rapport avec ces statistiques.
- Mise en forme : paragraphes courts, listes avec « - », **gras** pour les chiffres clés. Pas de tableaux.

Données (JSON, générées le {$resume['date_du_jour']}) :
TXT;
$systeme .= "\n" . json_encode($resume, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

/* ---------- Appel et trace ---------- */
try {
    $reponse = ia_demander($systeme, $messages);
} catch (IaException $e) {
    journaliser($db, 'assistant.question', [
        'resultat' => 'echec',
        'cible_type' => 'statistiques',
        'details' => ['Question' => mb_substr($question, 0, 300), 'Erreur' => $e->getMessage()],
    ]);
    repondre_json(['erreur' => $e->getMessage()], 502);
}

journaliser($db, 'assistant.question', [
    'cible_type' => 'statistiques',
    'details' => ['Question' => mb_substr($question, 0, 300)],
]);

repondre_json(['reponse' => $reponse]);
