<?php
/* =========================================================
   CONFIGURATION DE L'ASSISTANT IA — MODÈLE
   1. Copier ce fichier en « ia.local.php » (même dossier).
   2. Choisir le fournisseur et coller la clé API.
   « ia.local.php » est ignoré par git : la clé ne part jamais sur le dépôt.

   Fournisseurs possibles :
   - 'gemini'    : Google Gemini (offre gratuite, clé sur https://aistudio.google.com)
   - 'openai'    : OpenAI (payant à l'usage)
   - 'anthropic' : Claude d'Anthropic (payant à l'usage)
   - 'ollama'    : modèle installé sur le PC (gratuit, aucune donnée ne sort,
                   mais nécessite d'installer Ollama : https://ollama.com)
   ========================================================= */

return [
    'fournisseur' => 'gemini',

    'gemini' => [
        'cle'    => 'COLLER_ICI_LA_CLE_GEMINI',
        'modele' => 'gemini-3.8-flash',
        'url'    => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
    ],
    'openai' => [
        'cle'    => 'COLLER_ICI_LA_CLE_OPENAI',
        'modele' => 'gpt-5-mini',
        'url'    => 'https://api.openai.com/v1/chat/completions',
    ],
    'anthropic' => [
        'cle'    => 'COLLER_ICI_LA_CLE_ANTHROPIC',
        'modele' => 'claude-haiku-5-5',
        'url'    => 'https://api.anthropic.com/v1/messages',
    ],
    'ollama' => [
        'cle'    => '',
        'modele' => 'llama3.2',
        'url'    => 'http://localhost:11434/v1/chat/completions',
    ],

    // Garde-fous
    'delai_secondes'        => 45,  // temps d'attente maximum d'une réponse
    'max_tokens'            => 2000, // longueur maximale d'une réponse
    'questions_par_10_min'  => 20,  // limite par agent, pour maîtriser les coûts
    // Sous WAMP, si l'appel échoue avec « SSL certificate problem » :
    // télécharger https://curl.se/ca/cacert.pem et indiquer son chemin ici.
    'certificats_ca'        => null, // ex. 'C:/wamp64/cacert.pem'
];
