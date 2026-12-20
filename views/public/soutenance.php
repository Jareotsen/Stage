<?php
/* =========================================================
   SOUTENANCE — présentation animée (motion design), plein écran
   Navigation : → / Espace / Entrée / Page suivante = avancer
                ← / Retour arrière / Page précédente = reculer
                F = plein écran · T = chrono · Échap = fermer le zoom
   Les diapositives sont dessinées sur une scène 1600 × 900 mise à l'échelle :
   la mise en page est identique sur l'ordinateur et sur le vidéoprojecteur.
   ========================================================= */
require '../../config/database.php';

/* ---------- À adapter si besoin ---------- */
$presentateur = 'SAMAGANA KIELEBOLI Pierre Précieux Jokiel';
$encadreurPro = 'M. KOUMBA DITINGOU Murfy';
$encadreurAca = 'M. MAGANGA MIHINDOU Armel';
$session      = 'Session 2025-2026';

/* Chiffres réels de la plateforme (base MRRI) */
function compter(PDO $db, string $sql): int {
    try { return (int) $db->query($sql)->fetchColumn(); } catch (Throwable $e) { return 0; }
}
$chiffres = [
    ['structures',    compter($db, "SELECT COUNT(*) FROM structure"),                    'structures référencées'],
    ['consultations', compter($db, "SELECT COUNT(*) FROM consultations"),                'consultations publiées'],
    ['contributions', compter($db, "SELECT COUNT(*) FROM contributions"),                'avis citoyens reçus'],
    ['documents',     compter($db, "SELECT COUNT(*) FROM documents WHERE est_public = 1"), 'documents publics'],
];

$img = '../../publique/image/soutenance/';

function e(string $t): string { return htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); }

// Titre découpé lettre par lettre (animation d'entrée)
function lettres(string $texte, int $depart = 0): string {
    $html = '<span class="mo">';
    foreach (mb_str_split($texte) as $i => $l) {
        $html .= $l === ' ' ? '</span> <span class="mo">' : '<span class="lt" style="--i:' . ($i + $depart) . '">' . e($l) . '</span>';
    }
    return $html . '</span>';
}
// Phrase découpée mot par mot ; les mots entre *astérisques* sont mis en valeur
function mots(string $texte): string {
    $html = '';
    foreach (preg_split('/\s+/u', $texte) as $i => $m) {
        $fort = preg_match('/^\*(.+)\*([,?.]?)$/u', $m, $r);
        $html .= '<span class="mt' . ($fort ? ' fort' : '') . '" style="--i:' . $i . '">' . e($fort ? $r[1] . $r[2] : $m) . '</span> ';
    }
    return $html;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Soutenance — Plateforme de consultation publique · MRRI</title>
<link rel="icon" type="image/png" href="../../publique/image/mrri.png">
<link href="../../publique/vendor/fonts/fonts.css" rel="stylesheet">
<link href="../../publique/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root {
  --vert: #009E60; --vert-f: #00764A; --jaune: #FCD116; --bleu: #3A75C4; --bleu-f: #24569A;
  --nuit: #0A1A33; --nuit-2: #16305C; --encre: #14213D; --gris: #5B6576; --ligne: #E3E7EE; --fond: #F5F7FA;
  --titre: "Fraunces", Georgia, serif; --corps: "Public Sans", "Segoe UI", Arial, sans-serif;
  --ease: cubic-bezier(.2,.8,.2,1); --ressort: cubic-bezier(.3,1.5,.5,1);
}
* { box-sizing: border-box; }
html, body { height: 100%; margin: 0; overflow: hidden; background: #050E1F; font-family: var(--corps); color: var(--encre); }
img { display: block; max-width: 100%; }

/* ---------- Scène 16:9 mise à l'échelle ---------- */
.scene { position: absolute; top: 50%; left: 50%; width: 1600px; height: 900px; overflow: hidden; background: #fff; transform: translate(-50%, -50%) scale(var(--k, 1)); }
.diapo { position: absolute; inset: 0; padding: 96px 110px 90px; visibility: hidden; opacity: 0; transform: translateX(80px); transition: opacity .6s var(--ease), transform .8s var(--ease), visibility 0s .8s; }
.diapo.passe { transform: translateX(-80px); }
.diapo.actif { visibility: visible; opacity: 1; transform: none; transition: opacity .7s .25s var(--ease), transform .9s .25s var(--ease), visibility 0s; }
.diapo.sombre { background: radial-gradient(120% 90% at 80% 10%, var(--nuit-2) 0%, var(--nuit) 55%, #050E1F 100%); color: #fff; }
.diapo.douce { background: var(--fond); }

/* Rideau tricolore qui balaie l'écran à chaque changement */
.rideau { position: absolute; inset: 0; z-index: 50; display: flex; flex-direction: column; pointer-events: none; }
.rideau span { flex: 1; transform: scaleX(0); transform-origin: left; }
.rideau span:nth-child(1) { background: var(--vert); }
.rideau span:nth-child(2) { background: var(--jaune); }
.rideau span:nth-child(3) { background: var(--bleu); }
.rideau.go span { animation: rideau .9s cubic-bezier(.7,0,.3,1) both; }
.rideau.go span:nth-child(2) { animation-delay: .06s; }
.rideau.go span:nth-child(3) { animation-delay: .12s; }
.rideau.retour span { transform-origin: right; }
@keyframes rideau { 0% { transform: scaleX(0); } 45%, 55% { transform: scaleX(1); } 100% { transform: scaleX(0); transform-origin: right; } }
.rideau.retour.go span { animation-name: rideauR; }
@keyframes rideauR { 0% { transform: scaleX(0); transform-origin: right; } 45%, 55% { transform: scaleX(1); transform-origin: right; } 56% { transform-origin: left; } 100% { transform: scaleX(0); transform-origin: left; } }

/* ---------- Habillage commun ---------- */
.entete { position: absolute; top: 34px; left: 110px; right: 110px; z-index: 5; display: flex; align-items: center; justify-content: space-between; font-size: 14px; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: var(--gris); pointer-events: none; }
.sombre .entete { color: rgba(255,255,255,.55); }
.entete .chap { display: flex; align-items: center; gap: 14px; }
.entete .chap b { display: inline-flex; align-items: center; justify-content: center; min-width: 38px; height: 26px; padding: 0 8px; border-radius: 999px; background: var(--nuit); color: var(--jaune); letter-spacing: .05em; }
.sombre .entete .chap b { background: var(--jaune); color: var(--nuit); }
.entete img { height: 34px; width: auto; }

.surtitre { display: inline-block; margin-bottom: 14px; color: var(--vert-f); font-size: 15px; font-weight: 800; letter-spacing: .18em; text-transform: uppercase; }
.sombre .surtitre { color: var(--jaune); }
.idee { margin: 0 0 22px; font-family: var(--titre); font-size: 64px; font-weight: 600; line-height: 1.04; letter-spacing: -.015em; color: var(--encre); }
.sombre .idee { color: #fff; }
.idee em { font-style: normal; color: var(--vert-f); }
.sombre .idee em { color: var(--jaune); }
.chapo { max-width: 60ch; margin: 0; color: var(--gris); font-size: 22px; line-height: 1.6; }
.sombre .chapo { color: rgba(255,255,255,.78); }

/* ---------- Apparitions (déclenchées quand la diapo devient active) ---------- */
[data-a] { opacity: 0; }
.actif [data-a] { animation: monte .9s var(--ease) both; animation-delay: calc(.45s + var(--d, 0) * 1s); }
.actif [data-a="gauche"] { animation-name: gauche; }
.actif [data-a="droite"] { animation-name: droite; }
.actif [data-a="zoom"] { animation-name: zoom; animation-timing-function: var(--ressort); }
.actif [data-a="fondu"] { animation-name: fondu; }
@keyframes monte { from { opacity: 0; transform: translateY(40px); } to { opacity: 1; transform: none; } }
@keyframes gauche { from { opacity: 0; transform: translateX(-70px); } to { opacity: 1; transform: none; } }
@keyframes droite { from { opacity: 0; transform: translateX(70px); } to { opacity: 1; transform: none; } }
@keyframes zoom { from { opacity: 0; transform: scale(.7); } to { opacity: 1; transform: none; } }
@keyframes fondu { from { opacity: 0; } to { opacity: 1; } }

/* Étapes révélées une à une avec la touche « suivant » */
[data-f] { opacity: .0; transform: translateY(22px); transition: opacity .6s var(--ease), transform .6s var(--ease); }
[data-f].on { opacity: 1; transform: none; }

/* Lettres et mots */
.mo { white-space: nowrap; }
.lt { display: inline-block; opacity: 0; transform: translateY(.6em) rotate(8deg); }
.actif .lt { animation: lettre .9s cubic-bezier(.2,.8,.2,1.2) forwards; animation-delay: calc(.5s + var(--i) * .035s); }
@keyframes lettre { to { opacity: 1; transform: none; } }
.mt { display: inline-block; opacity: .12; transform: translateY(14px); filter: blur(6px); }
.actif .mt { animation: mot .7s var(--ease) forwards; animation-delay: calc(.7s + var(--i) * .16s); }
@keyframes mot { to { opacity: 1; transform: none; filter: none; } }

/* ---------- Barre basse : progression, compteur, chrono ---------- */
.pied { position: absolute; left: 0; right: 0; bottom: 0; z-index: 40; height: 6px; background: rgba(10,26,51,.08); }
.pied i { position: absolute; inset: 0; background: linear-gradient(90deg, var(--vert), var(--jaune), var(--bleu)); transform: scaleX(var(--p, 0)); transform-origin: left; transition: transform .8s var(--ease); }
.infos { position: absolute; right: 110px; bottom: 26px; z-index: 40; display: flex; align-items: center; gap: 22px; color: var(--gris); font-size: 14px; font-weight: 700; letter-spacing: .1em; font-variant-numeric: tabular-nums; transition: color .5s; }
.infos.clair { color: rgba(255,255,255,.6); }
.infos .num b { color: var(--encre); font-size: 18px; }
.infos.clair .num b { color: #fff; }
.chrono { display: none; align-items: center; gap: 6px; }
.chrono.on { display: inline-flex; }
.chrono.alerte { color: #C4161C; }
.aide { position: absolute; left: 110px; bottom: 26px; z-index: 40; color: var(--gris); font-size: 13px; opacity: .7; transition: opacity 1s 4s; }
.aide.cache { opacity: 0; }
.infos.clair ~ .aide { color: rgba(255,255,255,.55); }

/* =========================================================
   DIAPOS
   ========================================================= */

/* 01 — Titre */
.d-titre { display: flex; flex-direction: column; justify-content: center; padding-bottom: 210px; }
.d-titre .grille { position: absolute; inset: 0; background-image: linear-gradient(rgba(255,255,255,.045) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.045) 1px, transparent 1px); background-size: 64px 64px; mask-image: radial-gradient(70% 60% at 60% 40%, #000 30%, transparent 100%); }
.d-titre h1 { position: relative; margin: 0 0 26px; font-family: var(--titre); font-size: 104px; font-weight: 600; line-height: .98; letter-spacing: -.02em; }
.d-titre h1 .acc { color: var(--jaune); }
.d-titre .theme { position: relative; max-width: 54ch; margin: 0 0 40px; color: rgba(255,255,255,.8); font-size: 24px; line-height: 1.55; }
.d-titre .qui { position: relative; display: flex; gap: 56px; }
.d-titre .qui div { padding-left: 18px; border-left: 3px solid var(--jaune); }
.d-titre .qui small { display: block; margin-bottom: 4px; color: rgba(255,255,255,.55); font-size: 13px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
.d-titre .qui strong { font-size: 19px; font-weight: 600; }
.d-titre .sceau { position: absolute; top: 150px; right: 120px; width: 230px; opacity: .95; }
.d-titre .sceau img { width: 100%; border-radius: 50%; background: #fff; padding: 18px; box-shadow: 0 0 0 14px rgba(255,255,255,.06), 0 0 0 30px rgba(255,255,255,.03); }
.actif .d-titre-anneau { animation: tourne 40s linear infinite; }
.d-titre-anneau { position: absolute; inset: -44px; border: 2px dashed rgba(252,209,22,.35); border-radius: 50%; }
@keyframes tourne { to { transform: rotate(360deg); } }
.vagues { position: absolute; left: 0; right: 0; bottom: -1px; height: 170px; }
.vagues svg { position: absolute; bottom: 0; width: 200%; height: 100%; }
.actif .vagues .v1 { animation: vague 18s linear infinite; }
.actif .vagues .v2 { animation: vague 13s linear infinite reverse; }
.actif .vagues .v3 { animation: vague 24s linear infinite; }
@keyframes vague { to { transform: translateX(-50%); } }
.flottant { position: absolute; color: rgba(255,255,255,.12); font-size: var(--t); top: var(--y); left: var(--x); }
.actif .flottant { animation: flotte var(--du, 8s) ease-in-out infinite alternate; }
@keyframes flotte { to { transform: translateY(-26px) rotate(7deg); } }

/* 02 — Plan */
.plan { display: grid; grid-template-columns: repeat(3, 1fr); gap: 26px; margin-top: 44px; }
.partie { position: relative; min-height: 230px; padding: 28px 30px; border-top: 5px solid var(--c); border-radius: 6px 6px 18px 18px; background: #fff; box-shadow: 0 14px 34px rgba(10,26,51,.08); }
.partie .n { font-family: var(--titre); font-size: 50px; font-weight: 600; line-height: 1; color: var(--encre); }
.partie > i { position: absolute; top: 30px; right: 30px; color: var(--c); font-size: 34px; }
.partie b { display: block; margin: 16px 0 8px; font-family: var(--titre); font-size: 28px; font-weight: 600; line-height: 1.15; }
.partie p { margin: 0; color: var(--gris); font-size: 18px; line-height: 1.45; }

/* 03 — MRRI */
.d-mrri { display: grid; grid-template-columns: 1fr 640px; gap: 70px; align-items: center; }
.points { margin: 34px 0 0; padding: 0; list-style: none; }
.points li { display: flex; gap: 18px; align-items: flex-start; padding: 16px 0; border-top: 1px solid var(--ligne); font-size: 21px; line-height: 1.45; }
.points i { flex: none; display: flex; align-items: center; justify-content: center; width: 46px; height: 46px; border-radius: 12px; background: var(--fond); color: var(--vert-f); font-size: 22px; }
.points b { color: var(--encre); }
.reseau { position: relative; height: 600px; }
.reseau svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
.reseau path { fill: none; stroke: var(--ligne); stroke-width: 3; stroke-dasharray: 8 10; }
.reseau path.flux { stroke: var(--vert); stroke-dasharray: 600; stroke-dashoffset: 600; }
.actif .reseau path.flux { animation: trace 1.4s var(--ease) forwards; animation-delay: calc(1s + var(--d) * 1s); }
@keyframes trace { to { stroke-dashoffset: 0; } }
.noeud { position: absolute; display: flex; flex-direction: column; align-items: center; gap: 10px; width: 190px; text-align: center; font-size: 16px; font-weight: 700; translate: -50% -50%; }
.noeud span { display: flex; align-items: center; justify-content: center; width: 84px; height: 84px; border-radius: 50%; background: #fff; color: var(--nuit); font-size: 34px; box-shadow: 0 14px 34px rgba(10,26,51,.12); }
.noeud.centre { width: 240px; }
.noeud.centre span { width: 180px; height: 180px; padding: 22px; background: #fff; box-shadow: 0 0 0 14px rgba(0,158,96,.08), 0 0 0 30px rgba(0,158,96,.04), 0 20px 44px rgba(10,26,51,.16); }
.actif .noeud.centre span { animation: pulse 3s 2.4s ease-in-out infinite; }
@keyframes pulse { 50% { box-shadow: 0 0 0 22px rgba(0,158,96,.1), 0 0 0 44px rgba(0,158,96,.04), 0 20px 44px rgba(10,26,51,.16); } }
.dcsi { display: inline-flex; align-items: center; gap: 12px; margin-top: 26px; padding: 12px 20px; border-radius: 999px; background: var(--nuit); color: #fff; font-size: 17px; }
.dcsi i { color: var(--jaune); }

/* 04 — Constat */
.papiers { position: relative; display: grid; grid-template-columns: repeat(5, 1fr); gap: 22px; margin-top: 54px; }
.papier { position: relative; min-height: 300px; padding: 30px 24px; border-radius: 6px; background: #FFFDF6; box-shadow: 0 16px 34px rgba(74,63,42,.16); color: #4A3F2A; transform: rotate(var(--r)); }
.papier::before { content: ""; position: absolute; top: -14px; left: 50%; width: 80px; height: 26px; background: rgba(252,209,22,.55); transform: translateX(-50%) rotate(-3deg); }
.papier i { display: block; margin-bottom: 18px; color: #B4462A; font-size: 40px; }
.papier strong { display: block; margin-bottom: 10px; font-family: var(--titre); font-size: 25px; font-weight: 600; line-height: 1.15; color: var(--encre); }
.papier p { margin: 0; font-size: 17px; line-height: 1.5; color: #6B5D40; }
.actif .papier { animation: tombe 1s var(--ressort) both; animation-delay: calc(.6s + var(--d) * 1s); }
@keyframes tombe { from { opacity: 0; transform: translateY(-120px) rotate(calc(var(--r) * -4)); } to { opacity: 1; transform: rotate(var(--r)); } }
.tampon { position: absolute; right: 120px; top: 120px; padding: 12px 30px; border: 5px solid #C4161C; border-radius: 12px; color: #C4161C; font-family: var(--titre); font-size: 44px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; opacity: 0; }
.actif .tampon { animation: tampon .55s cubic-bezier(.5,0,.7,1.4) 2.4s forwards; }
@keyframes tampon { 0% { opacity: 0; transform: scale(2.6) rotate(-14deg); } 70% { opacity: 1; transform: scale(.92) rotate(-8deg); } 100% { opacity: 1; transform: scale(1) rotate(-8deg); } }

/* 05 — Problématique */
.d-pb { display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; }
.d-pb .guill { position: absolute; top: 70px; left: 90px; color: rgba(252,209,22,.14); font-family: var(--titre); font-size: 420px; line-height: 1; }
.question { max-width: 24ch; margin: 0; font-family: var(--titre); font-size: 62px; font-weight: 600; line-height: 1.2; }
.question .fort { color: var(--jaune); }
.d-pb .axes { display: flex; gap: 22px; margin-top: 56px; }
.d-pb .axes span { display: inline-flex; align-items: center; gap: 10px; padding: 12px 22px; border: 1px solid rgba(255,255,255,.2); border-radius: 999px; font-size: 18px; font-weight: 600; }
.d-pb .axes i { color: var(--vert); }

/* 06 — Solution (orbite) */
.d-sol { display: grid; grid-template-columns: 1fr 640px; gap: 60px; align-items: center; }
.fonctions { margin: 34px 0 0; padding: 0; list-style: none; counter-reset: f; }
.fonctions li { position: relative; padding: 18px 0 18px 72px; border-top: 1px solid var(--ligne); font-size: 21px; line-height: 1.45; counter-increment: f; }
.fonctions li::before { content: "0" counter(f); position: absolute; left: 0; top: 14px; color: var(--vert); font-family: var(--titre); font-size: 34px; font-weight: 700; }
.fonctions b { display: block; color: var(--encre); font-size: 23px; }
.fonctions span { color: var(--gris); font-size: 18px; }
.orbite { position: relative; width: 600px; height: 600px; margin: auto; }
.orbite .anneau { position: absolute; inset: 60px; border: 2px dashed var(--ligne); border-radius: 50%; }
.orbite .coeur { position: absolute; inset: 190px; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 20px; border-radius: 50%; background: var(--nuit); color: #fff; text-align: center; box-shadow: 0 0 0 16px rgba(10,26,51,.06), 0 0 0 34px rgba(10,26,51,.03); }
.orbite .coeur strong { font-family: var(--titre); font-size: 24px; font-weight: 600; line-height: 1.15; }
.orbite .coeur small { margin-top: 6px; color: rgba(255,255,255,.7); font-size: 14px; }
.orbite .piste { position: absolute; inset: 60px; }
@property --rot { syntax: '<angle>'; inherits: true; initial-value: 0deg; }
.actif .orbite .piste { animation: orbite 40s linear infinite; }
@keyframes orbite { to { --rot: 360deg; } }
.persona { position: absolute; top: 50%; left: 50%; width: 0; height: 0; transform: rotate(calc(var(--a) + var(--rot))) translate(240px) rotate(calc((var(--a) + var(--rot)) * -1)); }
.persona div { position: absolute; display: flex; flex-direction: column; align-items: center; gap: 8px; width: 160px; transform: translate(-50%, -50%); }
.persona span { display: flex; align-items: center; justify-content: center; width: 78px; height: 78px; border: 4px solid #fff; border-radius: 50%; background: var(--c); color: var(--t, #fff); font-size: 30px; box-shadow: 0 12px 26px rgba(10,26,51,.18); }
.persona em { padding: 4px 12px; border-radius: 999px; background: rgba(255,255,255,.95); font-size: 14px; font-style: normal; font-weight: 700; box-shadow: 0 4px 12px rgba(10,26,51,.08); }

.scrum { margin-top: 22px; padding: 20px 24px; border-radius: 18px; background: var(--nuit); color: #fff; }
.scrum > b { display: flex; align-items: center; gap: 12px; font-size: 20px; }
.scrum > b i { color: var(--jaune); font-size: 24px; }
.scrum p { margin: 6px 0 14px; color: rgba(255,255,255,.78); font-size: 17px; line-height: 1.45; }
.scrum .cycle { display: flex; align-items: center; justify-content: space-between; font-size: 16px; font-weight: 700; }
.scrum .cycle span { padding: 6px 14px; border-radius: 999px; background: rgba(255,255,255,.1); }
.scrum .cycle i { color: var(--jaune); }

/* 07 — Définition */
.definition { max-width: 1240px; margin: 34px 0 0; padding: 6px 0 6px 34px; border-left: 6px solid var(--jaune); font-family: var(--titre); font-size: 36px; line-height: 1.4; }
.definition b { color: var(--jaune); font-weight: 600; }
.reperes { display: grid; grid-template-columns: repeat(4, 1fr); gap: 22px; margin-top: 48px; }
.repere { padding: 26px 24px; border: 1px solid rgba(255,255,255,.14); border-radius: 18px; background: rgba(255,255,255,.06); }
.repere i { color: var(--jaune); font-size: 32px; }
.repere b { display: block; margin: 12px 0 6px; font-size: 22px; }
.repere p { margin: 0; color: rgba(255,255,255,.76); font-size: 18px; line-height: 1.45; }

/* 08 — Valeur ajoutée */
.compare { display: grid; grid-template-columns: 1fr 1fr; gap: 0; margin-top: 40px; overflow: hidden; border-radius: 22px; box-shadow: 0 30px 60px rgba(10,26,51,.13); }
.compare > div { padding: 34px 40px; }
.compare .av { background: repeating-linear-gradient(-45deg, #EDE6D6 0 14px, #E6DDC9 14px 28px); color: #4A3F2A; }
.compare .ap { background: linear-gradient(135deg, var(--nuit), var(--nuit-2)); color: #fff; }
.compare h3 { margin: 0 0 18px; font-family: var(--titre); font-size: 30px; font-weight: 600; }
.compare ul { margin: 0; padding: 0; list-style: none; }
.compare li { display: flex; gap: 14px; align-items: center; padding: 11px 0; font-size: 20px; border-top: 1px solid rgba(0,0,0,.07); }
.compare .ap li { border-color: rgba(255,255,255,.1); }
.compare .av i { color: #B4462A; }
.compare .ap i { color: var(--vert); }
.chiffres { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; margin-top: 34px; }
.chiffre { padding: 18px 22px; border-left: 4px solid var(--c); background: #fff; border-radius: 0 14px 14px 0; box-shadow: 0 10px 26px rgba(10,26,51,.06); }
.chiffre strong { display: block; font-family: var(--titre); font-size: 52px; font-weight: 600; line-height: 1; color: var(--encre); font-variant-numeric: tabular-nums; }
.chiffre span { color: var(--gris); font-size: 16px; }

/* 09 — Démarche */
.d-dem { display: flex; flex-direction: column; }
.frise { position: relative; display: grid; grid-template-columns: repeat(6, 1fr); gap: 18px; margin: auto 0; }
.frise::before { content: ""; position: absolute; top: 52px; left: 6%; right: 6%; height: 4px; border-radius: 4px; background: var(--ligne); }
.frise::after { content: ""; position: absolute; top: 52px; left: 6%; right: 6%; height: 4px; border-radius: 4px; background: linear-gradient(90deg, var(--vert), var(--jaune), var(--bleu)); transform: scaleX(0); transform-origin: left; }
.actif .frise::after { animation: barre 2.6s .6s var(--ease) forwards; }
@keyframes barre { to { transform: scaleX(1); } }
.jalon { position: relative; text-align: center; }
.jalon > span { position: relative; z-index: 1; display: flex; align-items: center; justify-content: center; width: 108px; height: 108px; margin: 0 auto 26px; border: 6px solid #fff; border-radius: 50%; background: var(--nuit); color: #fff; font-size: 40px; box-shadow: 0 0 0 1px var(--ligne), 0 12px 26px rgba(10,26,51,.14); }
.jalon b { display: block; margin-bottom: 10px; font-family: var(--titre); font-size: 28px; font-weight: 600; }
.jalon p { margin: 0 0 14px; color: var(--gris); font-size: 18px; line-height: 1.45; }
.jalon small { display: inline-block; padding: 6px 14px; border-radius: 999px; background: #E6F6EF; color: var(--vert-f); font-size: 15px; font-weight: 700; }

/* 10 / 11 / 12 — Diagrammes */
.d-uml { display: grid; grid-template-columns: 420px 1fr; gap: 50px; }
.onglets { display: flex; flex-direction: column; gap: 12px; margin-top: 30px; }
.onglet { display: flex; align-items: center; gap: 14px; padding: 15px 18px; border: 1px solid var(--ligne); border-radius: 14px; background: #fff; font-size: 18px; font-weight: 600; color: var(--gris); transition: all .45s var(--ease); }
.onglet i { display: flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 10px; background: var(--fond); font-size: 19px; transition: all .45s var(--ease); }
.onglet.on { border-color: var(--nuit); background: var(--nuit); color: #fff; transform: translateX(14px); box-shadow: 0 14px 30px rgba(10,26,51,.18); }
.onglet.on i { background: var(--jaune); color: var(--nuit); }
.cadre { position: relative; height: 700px; margin-top: 0; overflow: hidden; border-radius: 20px; background: #fff; box-shadow: 0 30px 60px rgba(10,26,51,.12); }
.cadre .vue { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; padding: 26px; opacity: 0; transform: scale(.94) translateY(20px); transition: opacity .6s var(--ease), transform .8s var(--ease); cursor: zoom-in; }
.cadre .vue.on { opacity: 1; transform: none; }
.cadre .vue img { max-height: 100%; width: auto; object-fit: contain; }
.legende { position: absolute; left: 22px; bottom: 18px; z-index: 2; padding: 7px 14px; border-radius: 999px; background: rgba(10,26,51,.86); color: #fff; font-size: 14px; font-weight: 600; }
.loupe { position: absolute; right: 20px; bottom: 18px; z-index: 2; display: flex; align-items: center; gap: 8px; padding: 7px 14px; border-radius: 999px; background: var(--jaune); color: var(--nuit); font-size: 13px; font-weight: 700; pointer-events: none; }

.d-seq { display: grid; grid-template-columns: 420px 1fr; gap: 50px; }
.couches { margin: 30px 0 0; padding: 0; list-style: none; }
.couches li { display: flex; align-items: center; gap: 14px; padding: 12px 0; font-size: 19px; border-top: 1px solid var(--ligne); }
.couches li span { flex: none; width: 16px; height: 16px; border-radius: 4px; background: var(--c); }
.defile { position: relative; height: 700px; margin-top: 0; overflow: hidden; border-radius: 20px; background: #fff; box-shadow: 0 30px 60px rgba(10,26,51,.12); cursor: zoom-in; }
.defile img { width: 100%; }
.actif .defile img { animation: defile 26s 1.4s ease-in-out infinite alternate; }
@keyframes defile { to { transform: translateY(calc(-100% + 700px)); } }
.defile::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 90px; background: linear-gradient(transparent, #fff); pointer-events: none; }

.d-merise { display: grid; grid-template-columns: 420px 1fr; gap: 50px; }
.d-uml .idee, .d-seq .idee, .d-merise .idee, .d-cap .idee { font-size: 52px; }
.pastilles { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 26px; }
.pastilles span { padding: 8px 14px; border-radius: 999px; background: #fff; border: 1px solid var(--ligne); font-size: 15px; font-weight: 600; }
.pastilles b { color: var(--vert-f); }
.fleche-mm { display: flex; align-items: center; gap: 14px; margin-top: 28px; font-family: var(--titre); font-size: 30px; font-weight: 600; }
.fleche-mm span { padding: 6px 16px; border-radius: 10px; background: var(--fond); color: var(--gris); transition: all .5s var(--ease); }
.fleche-mm span.on { background: var(--nuit); color: var(--jaune); }
.fleche-mm i { color: var(--vert); }

/* 13 — Étude comparative des outils */
.tableau { width: 100%; margin-top: 38px; border-collapse: separate; border-spacing: 0; font-size: 19px; }
.tableau th, .tableau td { padding: 16px 22px; text-align: left; border-bottom: 1px solid var(--ligne); }
.tableau thead th { color: var(--gris); font-size: 14px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
.tableau thead th.gagne { position: relative; color: var(--nuit); }
.tableau td:first-child { font-weight: 700; color: var(--encre); width: 230px; }
.tableau .gagne { background: rgba(0,158,96,.07); }
.tableau tr:last-child td.gagne { border-radius: 0 0 14px 14px; }
.tableau thead th.gagne { border-radius: 14px 14px 0 0; }
.note { display: flex; gap: 5px; margin-top: 8px; }
.note i { width: 30px; height: 8px; border-radius: 4px; background: var(--ligne); }
.note i.p { background: var(--c, var(--bleu)); transform: scaleX(0); transform-origin: left; }
.actif .note i.p { animation: barre .5s var(--ease) forwards; animation-delay: calc(1.2s + var(--d, 0) * 1s); }
.ruban { position: absolute; top: -18px; right: 14px; padding: 5px 12px; border-radius: 999px; background: var(--vert); color: #fff; font-size: 12px; letter-spacing: .1em; }
.verdict { display: flex; align-items: center; gap: 18px; margin-top: 30px; padding: 20px 26px; border-radius: 16px; background: var(--nuit); color: #fff; font-size: 20px; }
.verdict i { color: var(--jaune); font-size: 30px; }
.verdict b { color: var(--jaune); }

/* 14 — Types d'architecture */
.archis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 22px; margin-top: 44px; }
.archi { position: relative; display: flex; flex-direction: column; padding: 28px 24px; border: 2px solid var(--ligne); border-radius: 20px; background: #fff; }
.archi.choix { border-color: var(--vert); box-shadow: 0 24px 50px rgba(0,158,96,.18); }
.actif .archi.choix { animation: monte .9s var(--ease) both, eleve .6s 3s var(--ressort) forwards; animation-delay: calc(.45s + var(--d, 0) * 1s), 3s; }
@keyframes eleve { to { transform: translateY(-16px); } }
.archi .schema { height: 120px; margin-bottom: 18px; border-radius: 12px; background: var(--fond); }
.archi .schema svg { width: 100%; height: 100%; }
.archi h3 { margin: 0 0 6px; font-family: var(--titre); font-size: 26px; font-weight: 600; }
.archi p { margin: 0 0 16px; color: var(--gris); font-size: 16px; line-height: 1.5; }
.archi ul { margin: auto 0 0; padding: 0; list-style: none; font-size: 15px; }
.archi li { display: flex; gap: 8px; padding: 6px 0; border-top: 1px dashed var(--ligne); }
.archi li .bi-check-circle-fill { color: var(--vert); }
.archi li .bi-x-circle-fill { color: #C4161C; }
.archi .ruban { top: -15px; }

/* 15 — MVC dans le projet */
.d-mvc { display: grid; grid-template-columns: 860px 1fr; gap: 50px; }
.circuit { position: relative; width: 860px; height: 430px; margin-top: 70px; }
.circuit svg.liens { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
.circuit .liens path { fill: none; stroke: rgba(255,255,255,.18); stroke-width: 3; stroke-dasharray: 6 8; }
.bloc { position: absolute; width: 250px; padding: 16px 18px; border: 1px solid rgba(255,255,255,.14); border-radius: 18px; background: rgba(255,255,255,.06); backdrop-filter: blur(4px); translate: -50% -50%; }
.bloc .tete { display: flex; align-items: center; gap: 12px; margin-bottom: 8px; font-family: var(--titre); font-size: 25px; font-weight: 600; }
.bloc .tete i { display: flex; align-items: center; justify-content: center; width: 46px; height: 46px; border-radius: 12px; background: var(--c); color: var(--t, #fff); font-size: 22px; }
.bloc p { margin: 0; color: rgba(255,255,255,.72); font-size: 15px; line-height: 1.45; }
.bloc code { color: var(--jaune); font-size: 14px; }
.paquet { position: absolute; top: 0; left: 0; width: 22px; height: 22px; margin: -11px 0 0 -11px; border-radius: 50%; background: var(--jaune); box-shadow: 0 0 0 6px rgba(252,209,22,.25), 0 0 24px var(--jaune); offset-rotate: 0deg; opacity: 0; }
.actif .paquet { animation: circule 7s 1.6s linear infinite; }
@keyframes circule { 0% { offset-distance: 0%; opacity: 1; } 96% { opacity: 1; } 100% { offset-distance: 100%; opacity: 0; } }
.etiquette { position: absolute; padding: 4px 10px; border-radius: 6px; background: rgba(10,26,51,.9); color: rgba(255,255,255,.75); font-size: 13px; font-weight: 600; white-space: nowrap; translate: -50% -50%; }
.pourquoi { margin: 26px 0 0; padding: 0; list-style: none; }
.pourquoi li { display: flex; gap: 16px; padding: 15px 0; border-top: 1px solid rgba(255,255,255,.12); font-size: 18px; line-height: 1.45; color: rgba(255,255,255,.8); }
.pourquoi li i { flex: none; color: var(--jaune); font-size: 24px; }
.pourquoi b { display: block; color: #fff; font-size: 20px; }

/* 16 — Outils d'implémentation */
.outils { display: grid; grid-template-columns: repeat(4, 1fr); gap: 24px; margin-top: 56px; }
.outil { position: relative; display: flex; flex-direction: column; gap: 18px; align-items: flex-start; min-height: 220px; padding: 30px 26px; border-radius: 18px; background: #fff; box-shadow: 0 12px 30px rgba(10,26,51,.07); }
.outil > i { flex: none; display: flex; align-items: center; justify-content: center; width: 68px; height: 68px; border-radius: 18px; background: var(--c); color: #fff; font-size: 32px; }
.actif .outil > i { animation: rebond .7s var(--ressort) both; animation-delay: calc(.8s + var(--d, 0) * 1s); }
@keyframes rebond { from { transform: scale(0) rotate(-30deg); } to { transform: none; } }
.outil b { display: block; margin-bottom: 6px; font-size: 23px; }
.outil span { color: var(--gris); font-size: 17px; line-height: 1.45; }
.outil small { position: absolute; top: 14px; right: 16px; color: var(--gris); font-size: 11px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; opacity: .7; }
.dossiers { display: flex; gap: 14px; margin-top: 40px; font-family: ui-monospace, Consolas, monospace; font-size: 16px; }
.dossiers span { padding: 8px 14px; border-radius: 10px; background: var(--nuit); color: rgba(255,255,255,.85); }
.dossiers span b { color: var(--jaune); font-weight: 600; }

/* 17 — Captures */
.d-cap { display: grid; grid-template-columns: 360px 1fr; gap: 50px; }
.navigateur { position: relative; height: 700px; margin-top: 0; overflow: hidden; border-radius: 16px; background: #fff; box-shadow: 0 40px 80px rgba(10,26,51,.22); }
.navigateur .barre { display: flex; align-items: center; gap: 8px; height: 44px; padding: 0 16px; background: #E9EDF3; }
.navigateur .barre i { width: 12px; height: 12px; border-radius: 50%; background: #FF5F57; }
.navigateur .barre i:nth-child(2) { background: #FEBC2E; }
.navigateur .barre i:nth-child(3) { background: #28C840; }
.navigateur .url { flex: 1; margin-left: 14px; padding: 6px 14px; border-radius: 8px; background: #fff; color: var(--gris); font-size: 14px; }
.ecrans { position: absolute; inset: 44px 0 0; }
.ecran { position: absolute; inset: 0; opacity: 0; transform: scale(1.04); transition: opacity .7s var(--ease), transform 1.2s var(--ease); cursor: zoom-in; }
.ecran.on { opacity: 1; transform: none; }
.ecran img { width: 100%; height: 100%; object-fit: cover; object-position: top; }
.vignettes { display: flex; flex-direction: column; gap: 10px; margin-top: 26px; }
.vignette { display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-radius: 12px; font-size: 17px; font-weight: 600; color: var(--gris); transition: all .45s var(--ease); }
.vignette i { font-size: 19px; }
.vignette.on { background: var(--nuit); color: #fff; transform: translateX(12px); }
.vignette.on i { color: var(--jaune); }

/* 18 — Résultats */
.d-res { display: grid; grid-template-columns: 1fr 1fr; gap: 56px; }
.tests { margin: 26px 0 0; padding: 0; list-style: none; }
.tests li { display: flex; align-items: center; gap: 16px; padding: 13px 0; border-top: 1px solid var(--ligne); font-size: 18px; }
.tests li span { flex: 1; }
.tests li b { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; background: #E6F6EF; color: var(--vert-f); font-size: 14px; opacity: 0; transform: scale(.4); }
.actif .tests li b { animation: zoom .5s var(--ressort) forwards; animation-delay: calc(1.2s + var(--d) * 1s); }
.score { display: flex; align-items: baseline; gap: 12px; margin-top: 22px; font-family: var(--titre); }
.score strong { font-size: 96px; font-weight: 600; line-height: 1; color: var(--vert-f); }
.score span { color: var(--gris); font-size: 22px; font-family: var(--corps); }
.boucliers { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-top: 30px; }
.bouclier { display: flex; gap: 16px; padding: 26px 22px; border-radius: 16px; background: var(--nuit); color: #fff; }
.bouclier i { flex: none; color: var(--jaune); font-size: 26px; }
.bouclier b { display: block; margin-bottom: 4px; font-size: 20px; }
.bouclier span { color: rgba(255,255,255,.7); font-size: 15px; line-height: 1.4; }

.espaces { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; }
.espaces div { display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 20px 8px; border-radius: 16px; background: var(--fond); font-size: 16px; font-weight: 700; }
.espaces i { display: flex; align-items: center; justify-content: center; width: 52px; height: 52px; border-radius: 50%; background: #fff; color: var(--vert-f); font-size: 24px; box-shadow: 0 8px 18px rgba(10,26,51,.08); }

/* 19 — Conclusion & merci */
.d-fin { display: flex; flex-direction: column; justify-content: center; text-align: center; padding-bottom: 150px; }
.d-fin canvas { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.d-fin h2 { margin: 0 0 20px; font-family: var(--titre); font-size: 108px; font-weight: 600; line-height: 1; }
.d-fin h2 .acc { color: var(--jaune); }
.d-fin .chapo { margin: 0 auto 50px; }
.horizons { display: grid; grid-template-columns: repeat(3, 1fr); gap: 22px; max-width: 1200px; margin: 0 auto; text-align: left; }
.horizon { padding: 22px 24px; border: 1px solid rgba(255,255,255,.14); border-radius: 18px; background: rgba(255,255,255,.05); }
.horizon small { color: var(--jaune); font-size: 13px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
.horizon p { margin: 8px 0 0; color: rgba(255,255,255,.85); font-size: 18px; line-height: 1.45; }

/* ---------- Zoom plein écran des diagrammes et captures ---------- */
.zoom { position: fixed; inset: 0; z-index: 100; display: flex; align-items: flex-start; justify-content: center; overflow: auto; padding: 3vh 3vw; background: rgba(5,14,31,.94); opacity: 0; visibility: hidden; transition: opacity .35s, visibility 0s .35s; cursor: zoom-out; }
.zoom.on { opacity: 1; visibility: visible; transition: opacity .35s; }
.zoom img { width: auto; max-width: 100%; margin: auto; border-radius: 10px; background: #fff; box-shadow: 0 30px 80px rgba(0,0,0,.5); transform: scale(.94); transition: transform .45s var(--ease); }
.zoom.on img { transform: none; }
.zoom img.haut { max-width: min(100%, 1100px); }

@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after { animation-duration: .01s !important; animation-delay: 0s !important; animation-iteration-count: 1 !important; transition-duration: .01s !important; }
  .actif .defile img, .actif .paquet { animation: none !important; }
}
</style>
</head>
<body>

<div class="scene" id="scene">

  <!-- ===================== 01. TITRE ===================== -->
  <section class="diapo sombre d-titre" data-chap="Ouverture">
    <div class="grille" aria-hidden="true"></div>
    <?php foreach ([['bi-file-earmark-text','14%','6%','46px','8s'],['bi-chat-square-text','70%','10%','38px','7s'],['bi-bank','20%','58%','50px','9s'],['bi-megaphone','62%','52%','40px','10s'],['bi-people','40%','90%','36px','11s']] as [$ic,$y,$x,$t,$du]): ?>
      <span class="flottant" style="--y:<?= $y ?>;--x:<?= $x ?>;--t:<?= $t ?>;--du:<?= $du ?>" aria-hidden="true"><i class="bi <?= $ic ?>"></i></span>
    <?php endforeach; ?>
    <div class="sceau" data-a="zoom" style="--d:1.2"><div class="d-titre-anneau"></div><img src="../../publique/image/mrri.png" alt="Logo du MRRI"></div>
    <span class="surtitre" data-a="fondu" style="--d:0">Soutenance de stage · Génie informatique · INPTIC</span>
    <h1><?= lettres('Plateforme de') ?><br><span class="acc"><?= lettres('consultation publique', 13) ?></span></h1>
    <p class="theme" data-a style="--d:1.1">Conception et mise en place d'une plateforme web de consultations publiques et d'information sur les institutions coordonnées par le MRRI.</p>
    <div class="qui" data-a style="--d:1.35">
      <div><small>Présenté par</small><strong><?= e($presentateur) ?></strong></div>
      <div><small>Encadreur professionnel</small><strong><?= e($encadreurPro) ?></strong></div>
      <div><small>Encadreur académique</small><strong><?= e($encadreurAca) ?></strong></div>
    </div>
    <div class="vagues" aria-hidden="true">
      <svg class="v1" viewBox="0 0 2880 160" preserveAspectRatio="none"><path fill="#009E60" fill-opacity=".85" d="M0 90 C 240 40 480 140 720 90 S 1200 40 1440 90 S 1920 140 2160 90 S 2640 40 2880 90 V160 H0Z"/></svg>
      <svg class="v2" viewBox="0 0 2880 160" preserveAspectRatio="none"><path fill="#FCD116" fill-opacity=".9" d="M0 110 C 240 70 480 150 720 110 S 1200 70 1440 110 S 1920 150 2160 110 S 2640 70 2880 110 V160 H0Z"/></svg>
      <svg class="v3" viewBox="0 0 2880 160" preserveAspectRatio="none"><path fill="#3A75C4" d="M0 130 C 240 105 480 155 720 130 S 1200 105 1440 130 S 1920 155 2160 130 S 2640 105 2880 130 V160 H0Z"/></svg>
    </div>
  </section>

  <!-- ===================== 02. PLAN ===================== -->
  <section class="diapo douce" data-chap="Plan">
    <span class="surtitre" data-a="fondu">Sommaire</span>
    <h2 class="idee" data-a style="--d:.1">Plan de la <em>présentation</em></h2>
    <div class="plan">
      <?php
      $plan = [
          ['bi-bank', 'Contexte et problématique', 'Le MRRI, l\'existant et la question posée', 'var(--vert)'],
          ['bi-lightbulb', 'Solution proposée', 'La plateforme, la consultation publique, la valeur ajoutée', 'var(--jaune)'],
          ['bi-bezier2', 'Démarche et conception', 'Étapes du projet, diagrammes UML, modèles Merise', 'var(--bleu)'],
          ['bi-layers', 'Outils et architecture', 'Étude comparative, choix du MVC, implémentation', 'var(--vert)'],
          ['bi-window', 'Réalisation et résultats', 'Captures d\'écran, tests de recette, sécurité', 'var(--jaune)'],
          ['bi-flag', 'Conclusion', 'Bilan et perspectives', 'var(--bleu)'],
      ];
      foreach ($plan as $i => [$ic, $t, $p, $c]): ?>
        <div class="partie" data-a style="--d:<?= .3 + $i * .12 ?>;--c:<?= $c ?>"><span class="n"><?= $i + 1 ?></span><i class="bi <?= $ic ?>"></i><b><?= e($t) ?></b><p><?= e($p) ?></p></div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===================== 03. LE MRRI ===================== -->
  <section class="diapo d-mrri" data-chap="Contexte">
    <div>
      <span class="surtitre" data-a="fondu">La structure d'accueil</span>
      <h2 class="idee" data-a style="--d:.1">Le MRRI, <em>trait d'union</em> entre l'Exécutif et les Institutions</h2>
      <ul class="points">
        <li data-a="gauche" style="--d:.5"><i class="bi bi-arrow-repeat"></i><span><b>Pilote la réforme</b> et la modernisation de l'administration publique.</span></li>
        <li data-a="gauche" style="--d:.65"><i class="bi bi-diagram-3"></i><span><b>Coordonne</b> le Gouvernement, le Parlement et les Institutions constitutionnelles.</span></li>
        <li data-a="gauche" style="--d:.8"><i class="bi bi-buildings"></i><span><b>Suit les structures</b> (A.A.I, institutions) dont l'information doit être publique.</span></li>
      </ul>
      <div class="dcsi" data-a style="--d:1.1"><i class="bi bi-cpu"></i>Stage à la <b>DCSI</b> — Direction Centrale des Systèmes d'Information</div>
    </div>
    <div class="reseau" aria-hidden="true">
      <svg viewBox="0 0 640 600">
        <path d="M320 300 L110 110"/><path d="M320 300 L530 110"/><path d="M320 300 L110 490"/><path d="M320 300 L530 490"/>
        <path class="flux" d="M320 300 L110 110" style="--d:0"/><path class="flux" d="M320 300 L530 110" style="--d:.2"/>
        <path class="flux" d="M320 300 L110 490" style="--d:.4"/><path class="flux" d="M320 300 L530 490" style="--d:.6"/>
      </svg>
      <div class="noeud" style="left:110px;top:110px" data-a="zoom"><span><i class="bi bi-briefcase"></i></span>Gouvernement</div>
      <div class="noeud" style="left:530px;top:110px" data-a="zoom"><span><i class="bi bi-bank2"></i></span>Parlement</div>
      <div class="noeud" style="left:110px;top:490px" data-a="zoom"><span><i class="bi bi-columns-gap"></i></span>Institutions constitutionnelles</div>
      <div class="noeud" style="left:530px;top:490px" data-a="zoom"><span><i class="bi bi-shield-check"></i></span>Autorités administratives indépendantes</div>
      <div class="noeud centre" style="left:320px;top:300px" data-a="zoom"><span><img src="../../publique/image/mrri.png" alt=""></span></div>
    </div>
  </section>

  <!-- ===================== 04. LE CONSTAT ===================== -->
  <section class="diapo douce" data-chap="Contexte">
    <span class="surtitre" data-a="fondu">L'existant</span>
    <h2 class="idee" data-a style="--d:.1">Un circuit <em>100 % papier</em> et dispersé</h2>
    <p class="chapo" data-a style="--d:.25">Réunions physiques, courriers, documents imprimés : aucune base centralisée, aucun retour structuré des citoyens.</p>
    <div class="tampon" aria-hidden="true">Dispersé</div>
    <div class="papiers">
      <?php
      $constats = [
          ['bi-geo-alt', 'Déplacements', 'Consultation sur site, aux heures de bureau uniquement.', '-3deg'],
          ['bi-hourglass-split', 'Délais', 'Recherches manuelles longues dans les archives.', '2deg'],
          ['bi-droplet-half', 'Altération', 'Papier vulnérable : humidité, usure, perte.', '-1.5deg'],
          ['bi-diagram-2', 'Dispersion', 'Pas de source unique et à jour de l\'information.', '2.5deg'],
          ['bi-chat-square-dots', 'Participation', 'Aucun moyen simple et traçable de recueillir les avis.', '-2deg'],
      ];
      foreach ($constats as $i => [$ic, $t, $p, $r]): ?>
        <div class="papier" style="--r:<?= $r ?>;--d:<?= $i * .18 ?>"><i class="bi <?= $ic ?>"></i><strong><?= $t ?></strong><p><?= e($p) ?></p></div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===================== 05. PROBLÉMATIQUE ===================== -->
  <section class="diapo sombre d-pb" data-chap="Problématique">
    <span class="guill" aria-hidden="true">“</span>
    <span class="surtitre" data-a="fondu">Problématique</span>
    <p class="question"><?= mots('Comment permettre au MRRI de recueillir *à* *distance* et de manière *traçable* l\'avis des citoyens, tout en *centralisant* l\'information des institutions ?') ?></p>
    <div class="axes">
      <span data-a style="--d:3.4"><i class="bi bi-wifi"></i>À distance</span>
      <span data-a style="--d:3.55"><i class="bi bi-fingerprint"></i>Traçable</span>
      <span data-a style="--d:3.7"><i class="bi bi-collection"></i>Centralisé</span>
    </div>
  </section>

  <!-- ===================== 06. LA SOLUTION ===================== -->
  <section class="diapo d-sol" data-chap="Solution">
    <div>
      <span class="surtitre" data-a="fondu">Notre solution</span>
      <h2 class="idee" data-a style="--d:.1">Une <em>plateforme web</em> de consultation publique</h2>
      <ul class="fonctions">
        <li data-a="gauche" style="--d:.5"><b>Consulter</b><span>Publier et clôturer des consultations, classées par thème.</span></li>
        <li data-a="gauche" style="--d:.65"><b>Participer</b><span>Le citoyen vérifie son courriel, donne son avis, vote pour / contre.</span></li>
        <li data-a="gauche" style="--d:.8"><b>Informer</b><span>Fiches, actualités, documents et carte des structures, au même endroit.</span></li>
      </ul>
      <div class="scrum" data-a style="--d:1">
        <b><i class="bi bi-arrow-repeat"></i>Réalisée avec une méthode agile : Scrum</b>
        <p>Un développement par sprints, module par module, adapté à un projet individuel.</p>
        <div class="cycle"><span>Backlog</span><i class="bi bi-arrow-right"></i><span>Sprint</span><i class="bi bi-arrow-right"></i><span>Revue</span><i class="bi bi-arrow-right"></i><span>Incrément</span></div>
      </div>
    </div>
    <div class="orbite" data-a="zoom" style="--d:.3" aria-hidden="true">
      <div class="anneau"></div>
      <div class="coeur"><strong>4 profils,<br>1 plateforme</strong><small>chacun dans son périmètre</small></div>
      <div class="piste">
        <?php foreach ([['bi-people','Citoyen','var(--jaune)','var(--nuit)'],['bi-pin-map','Point focal','var(--vert)','#fff'],['bi-briefcase','Agent du ministère','var(--bleu)','#fff'],['bi-shield-lock','Super admin','var(--nuit)','#fff']] as $i => [$ic,$nom,$c,$t]): ?>
          <div class="persona" style="--a:<?= $i * 90 - 45 ?>deg"><div><span style="--c:<?= $c ?>;--t:<?= $t ?>"><i class="bi <?= $ic ?>"></i></span><em><?= $nom ?></em></div></div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ===================== 07. DÉFINITION ===================== -->
  <section class="diapo sombre" data-chap="Solution">
    <span class="surtitre" data-a="fondu">Définition</span>
    <h2 class="idee" data-a style="--d:.1">Qu'est-ce qu'une <em>consultation publique</em> ?</h2>
    <p class="definition" data-a="gauche" style="--d:.4">Une démarche par laquelle une autorité publique <b>recueille l'avis des citoyens</b> et des acteurs concernés sur un projet, un texte ou une politique, <b>avant de prendre sa décision</b>.</p>
    <div class="reperes">
      <?php foreach ([['bi-people','Qui ?','Citoyens, associations, entreprises et institutions concernées.'],['bi-file-earmark-text','Sur quoi ?','Un projet de texte, une réforme ou un service public.'],['bi-calendar-range','Comment ?','Une période ouverte, avec une date de début et une date de clôture.'],['bi-signpost-split','Pour quoi ?','Éclairer la décision : l\'avis est consultatif, l\'autorité décide.']] as $i => [$ic, $t, $p]): ?>
        <div class="repere" data-a style="--d:<?= .8 + $i * .15 ?>"><i class="bi <?= $ic ?>"></i><b><?= $t ?></b><p><?= e($p) ?></p></div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===================== 08. VALEUR AJOUTÉE ===================== -->
  <section class="diapo douce" data-chap="Solution">
    <span class="surtitre" data-a="fondu">Valeur ajoutée</span>
    <h2 class="idee" data-a style="--d:.1">Du guichet au <em>clic</em> : l'avis citoyen devient traçable</h2>
    <div class="compare">
      <div class="av" data-a="gauche" style="--d:.4">
        <h3>Avant</h3>
        <ul>
          <li><i class="bi bi-x-lg"></i>Se déplacer aux heures de bureau</li>
          <li><i class="bi bi-x-lg"></i>Avis oraux ou par courrier, non suivis</li>
          <li><i class="bi bi-x-lg"></i>Informations éparpillées dans des classeurs</li>
        </ul>
      </div>
      <div class="ap" data-a="droite" style="--d:.6">
        <h3>Avec la plateforme</h3>
        <ul>
          <li><i class="bi bi-check-lg"></i>Accessible 24 h / 24, depuis un téléphone</li>
          <li><i class="bi bi-check-lg"></i>Chaque avis horodaté, modéré et tracé (journal d'audit)</li>
          <li><i class="bi bi-check-lg"></i>Une fiche à jour par structure, tenue par son point focal</li>
        </ul>
      </div>
    </div>
    <div class="chiffres">
      <?php foreach ($chiffres as $i => [$cle, $n, $lib]): ?>
        <div class="chiffre" data-a style="--d:<?= .9 + $i * .12 ?>;--c:<?= ['var(--vert)','var(--jaune)','var(--bleu)','var(--nuit)'][$i] ?>"><strong data-compteur="<?= $n ?>"><?= $n ?></strong><span><?= $lib ?></span></div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===================== 09. DÉMARCHE ===================== -->
  <section class="diapo d-dem" data-chap="Conception">
    <span class="surtitre" data-a="fondu">Démarche</span>
    <h2 class="idee" data-a style="--d:.1">Six étapes, de l'<em>observation</em> à la recette</h2>
    <div class="frise">
      <?php
      $etapes = [
          ['bi-binoculars', 'Existant', 'Observation, entretiens avec la DCSI', 'Diagnostic'],
          ['bi-list-check', 'Besoins', 'Acteurs et fonctionnalités attendues', 'Cahier des charges'],
          ['bi-bezier2', 'Conception', 'Maquettes Figma, UML, Merise', 'Dossier de conception'],
          ['bi-code-slash', 'Réalisation', 'Développement itératif, module par module', 'Plateforme'],
          ['bi-bug', 'Tests', 'Fonctionnels, sécurité, affichage', 'Recette'],
          ['bi-easel', 'Présentation', 'Démonstration à la DCSI', 'Retours'],
      ];
      foreach ($etapes as $i => [$ic, $t, $p, $l]): ?>
        <div class="jalon" data-a="zoom" style="--d:<?= .5 + $i * .4 ?>"><span><i class="bi <?= $ic ?>"></i></span><b><?= $t ?></b><p><?= $p ?></p><small><?= $l ?></small></div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===================== 10. UML — CAS D'UTILISATION ===================== -->
  <section class="diapo douce d-uml" data-chap="Conception · UML">
    <div>
      <span class="surtitre" data-a="fondu">UML · Cas d'utilisation</span>
      <h2 class="idee" data-a style="--d:.1;font-size:54px">Qui fait <em>quoi</em> ?</h2>
      <p class="chapo" data-a style="--d:.2;font-size:19px">Quatre vues du diagramme. Chaque acteur n'agit que dans son périmètre.</p>
      <div class="onglets" data-a style="--d:.35">
        <div class="onglet on" data-vue="0"><i class="bi bi-people"></i>Citoyen</div>
        <div class="onglet" data-vue="1"><i class="bi bi-key"></i>Authentification</div>
        <div class="onglet" data-vue="2"><i class="bi bi-pin-map"></i>Point focal</div>
        <div class="onglet" data-vue="3"><i class="bi bi-briefcase"></i>Agent &amp; super admin</div>
      </div>
    </div>
    <div class="cadre" data-a="droite" style="--d:.3" data-etapes="3">
      <?php foreach (['uc_citoyen.png' => '(a) Citoyen', 'uc_authentification.png' => '(b) Authentification du personnel', 'uc_point_focal.png' => '(c) Point focal', 'uc_agent_admin.png' => '(d) Agent du ministère et super administrateur'] as $f => $l): ?>
        <div class="vue"><img src="<?= $img . $f ?>" alt="Diagramme de cas d'utilisation — <?= e($l) ?>" data-zoom></div>
      <?php endforeach; ?>
      <span class="legende">Diagramme de cas d'utilisation</span>
      <span class="loupe"><i class="bi bi-zoom-in"></i>Cliquer pour agrandir</span>
    </div>
  </section>

  <!-- ===================== 11. UML — SÉQUENCE ===================== -->
  <section class="diapo douce d-seq" data-chap="Conception · UML">
    <div>
      <span class="surtitre" data-a="fondu">UML · Diagramme de séquence</span>
      <h2 class="idee" data-a style="--d:.1">Le point focal, <em>pas à pas</em></h2>
      <p class="chapo" data-a style="--d:.2;font-size:19px">Connexion, tableau de bord, création et clôture d'une consultation, publication d'actualités et de documents.</p>
      <ul class="couches">
        <li data-a="gauche" style="--d:.5"><span style="--c:var(--jaune)"></span><b>Vue</b>&nbsp;— HTML / Bootstrap</li>
        <li data-a="gauche" style="--d:.6"><span style="--c:var(--vert)"></span><b>Contrôleur</b>&nbsp;— PHP</li>
        <li data-a="gauche" style="--d:.7"><span style="--c:var(--bleu)"></span><b>Modèle</b>&nbsp;— PDO</li>
        <li data-a="gauche" style="--d:.8"><span style="--c:var(--nuit)"></span><b>Base</b>&nbsp;— MySQL</li>
      </ul>
    </div>
    <div class="defile" data-a="droite" style="--d:.3">
      <img src="<?= $img ?>seq_point_focal.png" alt="Diagramme de séquence du point focal" data-zoom>
      <span class="loupe"><i class="bi bi-zoom-in"></i>Cliquer pour agrandir</span>
    </div>
  </section>

  <!-- ===================== 12. MERISE ===================== -->
  <section class="diapo douce d-merise" data-chap="Conception · Merise">
    <div>
      <span class="surtitre" data-a="fondu">Merise · Base de données</span>
      <h2 class="idee" data-a style="--d:.1">Des données <em>pensées</em> avant d'être codées</h2>
      <div class="fleche-mm" data-a style="--d:.3"><span class="on" data-mm="0">MCD</span><i class="bi bi-arrow-right"></i><span data-mm="1">MLD</span><i class="bi bi-arrow-right"></i><span>MySQL</span></div>
      <div class="pastilles" data-a style="--d:.5">
        <span><b>14</b> entités</span><span><b>17</b> associations</span><span>InnoDB</span><span>utf8mb4</span><span>Clés étrangères</span><span>Index</span>
      </div>
      <p class="chapo" data-a style="--d:.6;font-size:18px;margin-top:26px">Un vote par courriel et par contribution (<code>UNIQUE</code>), un journal d'audit en ajout seul (déclencheurs).</p>
    </div>
    <div class="cadre" data-a="droite" style="--d:.3" data-etapes="1">
      <div class="vue"><img src="<?= $img ?>mcd_plateforme_mrri.svg" alt="Modèle conceptuel des données (MCD)" data-zoom></div>
      <div class="vue"><img src="<?= $img ?>mld_plateforme_mrri.svg" alt="Modèle logique des données (MLD)" data-zoom></div>
      <span class="legende" data-leg="Modèle Conceptuel des Données|Modèle Logique des Données">Modèle Conceptuel des Données</span>
      <span class="loupe"><i class="bi bi-zoom-in"></i>Cliquer pour agrandir</span>
    </div>
  </section>

  <!-- ===================== 13. ANALYSE DES OUTILS ===================== -->
  <section class="diapo" data-chap="Analyse des outils">
    <span class="surtitre" data-a="fondu">Étude comparative</span>
    <h2 class="idee" data-a style="--d:.1">CMS, framework ou <em>PHP natif</em> ?</h2>
    <?php
    // [critère, [CMS, Laravel, PHP natif]] : texte + note sur 5
    $criteres = [
        ['Personnalisation', [['Limitée par les extensions', 2], ['Très élevée, dans le cadre', 4], ['Totale', 5]]],
        ['Légèreté',         [['Lourd', 1], ['Moyenne', 3], ['Léger', 5]]],
        ['Apprentissage',    [['Simple puis complexe', 3], ['Élevé', 2], ['Accessible', 4]]],
        ['Dépendances',      [['Nombreuses extensions', 1], ['Composer + paquets', 2], ['Très peu', 5]]],
        ['Sécurité',         [['Cible fréquente', 2], ['Protections intégrées', 5], ['Requêtes préparées', 4]]],
    ];
    ?>
    <table class="tableau" data-a style="--d:.3">
      <thead><tr><th>Critère</th><th>CMS (WordPress)</th><th>Framework (Laravel)</th><th class="gagne">PHP natif + PDO<span class="ruban">Retenu</span></th></tr></thead>
      <tbody>
        <?php foreach ($criteres as $l => [$crit, $cols]): ?>
          <tr>
            <td><?= $crit ?></td>
            <?php foreach ($cols as $c => [$txt, $note]): ?>
              <td class="<?= $c === 2 ? 'gagne' : '' ?>"><?= e($txt) ?>
                <div class="note" style="--c:<?= ['#B4462A', 'var(--bleu)', 'var(--vert)'][$c] ?>"><?php for ($k = 1; $k <= 5; $k++): ?><i class="<?= $k <= $note ? 'p' : '' ?>" style="--d:<?= $l * .12 + $k * .05 ?>"></i><?php endfor; ?></div>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="verdict" data-a style="--d:2.2"><i class="bi bi-trophy"></i><span><b>Résultat :</b> PHP 8 natif + PDO — contrôle total du code, exécution légère, requêtes préparées contre l'injection SQL, et maîtrisé en formation.</span></div>
  </section>

  <!-- ===================== 14. TYPES D'ARCHITECTURE ===================== -->
  <section class="diapo douce" data-chap="Architecture">
    <span class="surtitre" data-a="fondu">Architectures logicielles</span>
    <h2 class="idee" data-a style="--d:.1">Quatre façons d'organiser le code</h2>
    <div class="archis">
      <?php
      $archis = [
          ['Monolithe procédural', 'Requêtes SQL, HTML et logique mélangés dans chaque page.', [[1,'Rapide au début'],[0,'Code « spaghetti »'],[0,'Maintenance difficile']], '<rect x="70" y="22" width="100" height="76" rx="8" fill="#B4462A" opacity=".85"/><path d="M85 40h70M85 52h50M85 64h62M85 76h40" stroke="#fff" stroke-width="3"/>', false],
          ['MVC', 'Modèle (données), Vue (affichage), Contrôleur (traitements) séparés.', [[1,'Responsabilités séparées'],[1,'Adapté au web PHP'],[1,'Simple à maintenir']], '<rect x="18" y="40" width="60" height="40" rx="8" fill="#FCD116"/><rect x="90" y="40" width="60" height="40" rx="8" fill="#009E60"/><rect x="162" y="40" width="60" height="40" rx="8" fill="#3A75C4"/><text x="48" y="66" text-anchor="middle" font-weight="700" font-size="16" fill="#0A1A33">V</text><text x="120" y="66" text-anchor="middle" font-weight="700" font-size="16" fill="#fff">C</text><text x="192" y="66" text-anchor="middle" font-weight="700" font-size="16" fill="#fff">M</text>', true],
          ['MVVM', 'Vue liée à un « ViewModel » par liaison de données.', [[1,'Interfaces très riches'],[0,'Pensé pour le front (Angular, Vue.js)'],[0,'Surdimensionné ici']], '<rect x="18" y="40" width="60" height="40" rx="8" fill="#5B6576"/><rect x="90" y="40" width="60" height="40" rx="8" fill="#8892A6"/><rect x="162" y="40" width="60" height="40" rx="8" fill="#5B6576"/><path d="M78 60h12M150 60h12" stroke="#0A1A33" stroke-width="3"/>', false],
          ['Microservices', 'Chaque fonction est un service indépendant (API).', [[1,'Montée en charge'],[0,'Infrastructure lourde'],[0,'Trop complexe pour une équipe d\'une personne']], '<circle cx="60" cy="40" r="16" fill="#3A75C4"/><circle cx="120" cy="80" r="16" fill="#3A75C4"/><circle cx="180" cy="40" r="16" fill="#3A75C4"/><circle cx="120" cy="30" r="12" fill="#24569A"/><path d="M60 40L120 80L180 40M120 30v50" stroke="#0A1A33" stroke-width="2" opacity=".4"/>', false],
      ];
      foreach ($archis as $i => [$t, $p, $pts, $svg, $choix]): ?>
        <div class="archi<?= $choix ? ' choix' : '' ?>" data-a style="--d:<?= .4 + $i * .2 ?>">
          <?php if ($choix): ?><span class="ruban">Retenue</span><?php endif; ?>
          <div class="schema"><svg viewBox="0 0 240 120" aria-hidden="true"><?= $svg ?></svg></div>
          <h3><?= $t ?></h3><p><?= e($p) ?></p>
          <ul><?php foreach ($pts as [$ok, $txt]): ?><li><i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-x-circle-fill' ?>"></i><?= e($txt) ?></li><?php endforeach; ?></ul>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- ===================== 15. MVC DANS LE PROJET ===================== -->
  <section class="diapo sombre d-mvc" data-chap="Architecture">
    <div>
      <span class="surtitre" data-a="fondu">Architecture retenue</span>
      <h2 class="idee" data-a style="--d:.1;font-size:56px">MVC, sur une base <em>client‑serveur</em> 3&nbsp;tiers</h2>
      <div class="circuit">
        <svg class="liens" viewBox="0 0 860 430" aria-hidden="true"><path d="M130 90 L724 90 L724 330 L724 90 L427 90 L427 330 L130 330 L130 90"/></svg>
        <div class="paquet" style="offset-path: path('M130 90 L724 90 L724 330 L724 90 L427 90 L427 330 L130 330 L130 90');" aria-hidden="true"></div>
        <div class="bloc" style="left:130px;top:90px;--c:#fff;--t:var(--nuit);--d:.5" data-a="zoom"><div class="tete"><i class="bi bi-laptop"></i>Navigateur</div><p>L'utilisateur envoie une requête HTTP.</p></div>
        <div class="bloc" style="left:427px;top:90px;--c:var(--vert);--d:.7" data-a="zoom"><div class="tete"><i class="bi bi-cpu"></i>Contrôleur</div><p>Session, rôle, jeton CSRF, validation<br><code>includes/auth.php</code></p></div>
        <div class="bloc" style="left:724px;top:90px;--c:var(--bleu);--d:.9" data-a="zoom"><div class="tete"><i class="bi bi-boxes"></i>Modèle</div><p>PDO + requêtes préparées<br><code>config/database.php</code></p></div>
        <div class="bloc" style="left:724px;top:330px;--c:#00758F;--d:1.1" data-a="zoom"><div class="tete"><i class="bi bi-database"></i>MySQL</div><p>Tables InnoDB, clés étrangères, index.</p></div>
        <div class="bloc" style="left:427px;top:330px;--c:var(--jaune);--t:var(--nuit);--d:1.3" data-a="zoom"><div class="tete"><i class="bi bi-window"></i>Vue</div><p>HTML + Bootstrap<br><code>views/&lt;profil&gt;/*.php</code></p></div>
        <span class="etiquette" style="left:278px;top:330px">page HTML</span>
        <span class="etiquette" style="left:575px;top:90px">données</span>
        <span class="etiquette" style="left:724px;top:210px">SQL</span>
      </div>
    </div>
    <div>
      <ul class="pourquoi" style="margin-top:150px">
        <li data-a="droite" style="--d:.8"><i class="bi bi-layers"></i><div><b>Séparation des responsabilités</b>Chaque couche évolue sans casser les autres.</div></li>
        <li data-a="droite" style="--d:.95"><i class="bi bi-tools"></i><div><b>Maintenance facilitée</b>Fonctions communes regroupées dans <code style="color:var(--jaune)">includes/</code>.</div></li>
        <li data-a="droite" style="--d:1.1"><i class="bi bi-shield-lock"></i><div><b>Sécurité centralisée</b>Droits et CSRF vérifiés avant tout accès aux données.</div></li>
        <li data-a="droite" style="--d:1.25"><i class="bi bi-arrow-up-right-circle"></i><div><b>Évolutif</b>Migration naturelle vers Laravel, lui-même MVC.</div></li>
      </ul>
    </div>
  </section>

  <!-- ===================== 16. OUTILS D'IMPLÉMENTATION ===================== -->
  <section class="diapo douce" data-chap="Implémentation">
    <span class="surtitre" data-a="fondu">Outils d'implémentation</span>
    <h2 class="idee" data-a style="--d:.1">La <em>boîte à outils</em> du projet</h2>
    <div class="outils">
      <?php
      $outils = [
          ['bi-code-square', '#0078D4', 'Visual Studio Code', 'Éditeur de code', 'Éditeur'],
          ['bi-server', '#E6007E', 'WampServer', 'Apache, PHP 8, MySQL 8 en local', 'Serveur'],
          ['bi-filetype-php', '#777BB4', 'PHP 8 + PDO', 'Traitements serveur, accès aux données', 'Back-end'],
          ['bi-database', '#00758F', 'MySQL · phpMyAdmin', 'Stockage et administration', 'Données'],
          ['bi-bootstrap', '#7952B3', 'Bootstrap 5', 'Interfaces adaptées à tous les écrans', 'Front-end'],
          ['bi-filetype-html', '#E34F26', 'HTML5 · CSS3 · JS', 'Vues, animations, recherche en direct', 'Front-end'],
          ['bi-box-seam', '#C17A2B', 'vendor / Composer', 'PHPMailer (courriels), Leaflet (carte), Bootstrap Icons', 'Librairies'],
          ['bi-vector-pen', '#0ACF83', 'Figma · draw.io · Git', 'Maquettes, diagrammes, versions', 'Conception'],
      ];
      foreach ($outils as $i => [$ic, $c, $t, $s, $cat]): ?>
        <div class="outil" data-a style="--d:<?= .3 + $i * .1 ?>"><i class="bi <?= $ic ?>" style="--c:<?= $c ?>;--d:<?= $i * .1 ?>"></i><div><b><?= $t ?></b><span><?= e($s) ?></span></div><small><?= $cat ?></small></div>
      <?php endforeach; ?>
    </div>
    <div class="dossiers" data-a style="--d:1.3">
      <span><b>views/</b> vues par profil</span><span><b>includes/</b> fonctions communes</span><span><b>config/</b> connexion</span><span><b>publique/</b> CSS, JS, images</span><span><b>vendor/</b> librairies</span>
    </div>
  </section>

  <!-- ===================== 17. CAPTURES D'ÉCRAN ===================== -->
  <section class="diapo douce d-cap" data-chap="Réalisation">
    <div>
      <span class="surtitre" data-a="fondu">Captures d'écran</span>
      <h2 class="idee" data-a style="--d:.1;font-size:56px">La plateforme <em>en action</em></h2>
      <?php
      $captures = [
          ['capture_accueil.png', 'bi-house', 'Accueil', 'accueil.php'],
          ['capture_catalogue.png', 'bi-grid', 'Catalogue des structures', 'catalogue.php'],
          ['capture_localisation.png', 'bi-geo-alt', 'Carte des structures', 'localisation.php'],
          ['capture_consultations.png', 'bi-chat-square-text', 'Consultations publiques', 'consultations.php'],
          ['capture_consultation_detail.png', 'bi-hand-index', 'Participer à une consultation', 'consultation_detail.php'],
          ['capture_dashboard_point_focal.png', 'bi-speedometer2', 'Tableau de bord point focal', 'point_focal/dashboard.php'],
      ];
      ?>
      <div class="vignettes" data-a style="--d:.3">
        <?php foreach ($captures as $i => [, $ic, $l]): ?><div class="vignette<?= $i ? '' : ' on' ?>"><i class="bi <?= $ic ?>"></i><?= $l ?></div><?php endforeach; ?>
      </div>
    </div>
    <div class="navigateur" data-a="droite" style="--d:.3" data-etapes="<?= count($captures) - 1 ?>">
      <div class="barre"><i></i><i></i><i></i><span class="url">localhost / maquette / views / <span data-url><?= $captures[0][3] ?></span></span></div>
      <div class="ecrans">
        <?php foreach ($captures as $i => [$f, , $l, $u]): ?>
          <div class="ecran<?= $i ? '' : ' on' ?>" data-u="<?= $u ?>"><img src="<?= $img . $f ?>" alt="Capture : <?= e($l) ?>" data-zoom loading="lazy"></div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ===================== 18. RÉSULTATS ===================== -->
  <section class="diapo d-res" data-chap="Résultats">
    <div>
      <span class="surtitre" data-a="fondu">Tests de recette</span>
      <h2 class="idee" data-a style="--d:.1">Une plateforme <em>validée</em></h2>
      <div class="score" data-a style="--d:.3"><strong>7/7</strong><span>tests conformes</span></div>
      <ul class="tests">
        <?php
        $tests = ['Connexion avec identifiants valides', 'Blocage après échecs répétés', 'Accès à la page d\'un autre profil refusé',
                  'Clôture d\'une consultation d\'une autre structure refusée', 'Fichier non autorisé rejeté', 'Affichage téléphone et ordinateur',
                  'Fichier de configuration inaccessible'];
        foreach ($tests as $i => $t): ?>
          <li data-a="gauche" style="--d:<?= .4 + $i * .08 ?>"><span><?= e($t) ?></span><b style="--d:<?= $i * .15 ?>"><i class="bi bi-check2"></i>Conforme</b></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <span class="surtitre" data-a="fondu" style="--d:.2">Sécurité intégrée</span>
      <div class="boucliers">
        <?php foreach ([['bi-key','Mots de passe hachés','bcrypt, provisoire à changer'],['bi-shield-check','Jetons CSRF','sur chaque formulaire'],['bi-braces','Requêtes préparées','contre l\'injection SQL'],['bi-stopwatch','Anti force brute','blocage temporaire'],['bi-file-earmark-lock','Fichiers contrôlés','type réel et taille'],['bi-journal-check','Journal d\'audit','ajout seul, non modifiable']] as $i => [$ic,$t,$s]): ?>
          <div class="bouclier" data-a="zoom" style="--d:<?= .6 + $i * .12 ?>"><i class="bi <?= $ic ?>"></i><div><b><?= $t ?></b><span><?= e($s) ?></span></div></div>
        <?php endforeach; ?>
      </div>
      <span class="surtitre" data-a="fondu" style="--d:1.2;margin-top:40px">5 espaces livrés</span>
      <div class="espaces">
        <?php foreach ([['bi-globe2','Public'],['bi-person-check','Citoyen'],['bi-pin-map','Point focal'],['bi-briefcase','Agent'],['bi-shield-lock','Super admin']] as $i => [$ic, $t]): ?>
          <div data-a="zoom" style="--d:<?= 1.3 + $i * .1 ?>"><i class="bi <?= $ic ?>"></i><?= $t ?></div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- ===================== 19. CONCLUSION & MERCI ===================== -->
  <section class="diapo sombre d-fin" data-chap="Conclusion" id="diapo-fin">
    <canvas id="confettis" aria-hidden="true"></canvas>
    <span class="surtitre" data-a="fondu">Conclusion</span>
    <h2><?= lettres('Merci de votre') ?> <span class="acc"><?= lettres('attention', 15) ?></span></h2>
    <p class="chapo" data-a style="--d:1">La plateforme répond à la problématique : l'avis citoyen est recueilli à distance et tracé, l'information des institutions est centralisée.</p>
    <div class="horizons">
      <div class="horizon" data-a style="--d:1.3"><small>Court terme</small><p>Former les points focaux et les agents à la mise à jour des informations.</p></div>
      <div class="horizon" data-a style="--d:1.45"><small>Moyen terme</small><p>Déployer sur un serveur de production avec sauvegardes automatiques.</p></div>
      <div class="horizon" data-a style="--d:1.6"><small>Long terme</small><p>Migrer vers Laravel et ouvrir la plateforme à d'autres ministères.</p></div>
    </div>
    <div class="vagues" aria-hidden="true">
      <svg class="v1" viewBox="0 0 2880 160" preserveAspectRatio="none"><path fill="#009E60" fill-opacity=".85" d="M0 110 C 240 60 480 150 720 110 S 1200 60 1440 110 S 1920 150 2160 110 S 2640 60 2880 110 V160 H0Z"/></svg>
      <svg class="v2" viewBox="0 0 2880 160" preserveAspectRatio="none"><path fill="#FCD116" fill-opacity=".9" d="M0 125 C 240 95 480 155 720 125 S 1200 95 1440 125 S 1920 155 2160 125 S 2640 95 2880 125 V160 H0Z"/></svg>
      <svg class="v3" viewBox="0 0 2880 160" preserveAspectRatio="none"><path fill="#3A75C4" d="M0 140 C 240 120 480 158 720 140 S 1200 120 1440 140 S 1920 158 2160 140 S 2640 120 2880 140 V160 H0Z"/></svg>
    </div>
  </section>

  <!-- Habillage permanent -->
  <div class="entete" id="entete" aria-hidden="true"><span class="chap"><b id="num-chap">01</b><span id="nom-chap"></span></span><span>MRRI · DCSI</span></div>
  <div class="rideau" id="rideau" aria-hidden="true"><span></span><span></span><span></span></div>
  <div class="pied" aria-hidden="true"><i id="progression"></i></div>
  <div class="infos" id="infos"><span class="chrono" id="chrono"><i class="bi bi-stopwatch"></i><span>00:00</span></span><span class="num"><b id="num">01</b> / <span id="total">19</span></span></div>
  <div class="aide" id="aide">← → pour naviguer · F plein écran · T chrono</div>
</div>

<div class="zoom" id="zoom" role="dialog" aria-label="Image agrandie"><img alt=""></div>

<script>
(function () {
    const scene = document.getElementById('scene');
    const diapos = Array.from(scene.querySelectorAll('.diapo'));
    const rideau = document.getElementById('rideau');
    const zoom = document.getElementById('zoom');
    const total = diapos.length;
    let courante = -1;

    /* ---------- Mise à l'échelle 1600 × 900 ---------- */
    function ajuster() {
        const k = Math.min(window.innerWidth / 1600, window.innerHeight / 900);
        scene.style.setProperty('--k', k);
    }
    window.addEventListener('resize', ajuster);
    ajuster();

    /* ---------- Étapes internes (onglets UML, MCD → MLD, captures) ---------- */
    // Chaque diapo peut avoir un « lecteur » d'étapes : n étapes supplémentaires avant de passer à la suivante.
    const lecteurs = new Map();
    diapos.forEach(function (d) {
        const cadre = d.querySelector('[data-etapes]');
        if (!cadre) return;
        const max = parseInt(cadre.dataset.etapes, 10);
        const vues = cadre.querySelectorAll('.vue, .ecran');
        const onglets = d.querySelectorAll('.onglet, .vignette');
        const mm = d.querySelectorAll('[data-mm]');
        const leg = d.querySelector('[data-leg]');
        const url = d.querySelector('[data-url]');
        let etape = 0;
        function afficher(n) {
            etape = n;
            vues.forEach(function (v, i) { v.classList.toggle('on', i === n); });
            onglets.forEach(function (o, i) { o.classList.toggle('on', i === n); });
            mm.forEach(function (m, i) { m.classList.toggle('on', i === n); });
            if (leg) leg.textContent = leg.dataset.leg.split('|')[n];
            if (url) url.textContent = vues[n].dataset.u;
        }
        onglets.forEach(function (o, i) { o.style.cursor = 'pointer'; o.addEventListener('click', function () { afficher(i); }); });
        mm.forEach(function (m, i) { m.style.cursor = 'pointer'; m.addEventListener('click', function () { afficher(i); }); });
        lecteurs.set(d, {
            suivant: function () { if (etape < max) { afficher(etape + 1); return true; } return false; },
            precedent: function () { if (etape > 0) { afficher(etape - 1); return true; } return false; },
            debut: function () { afficher(0); },
            fin: function () { afficher(max); }
        });
        afficher(0);
    });

    /* ---------- Changement de diapo ---------- */
    function aller(n, sens) {
        n = Math.max(0, Math.min(total - 1, n));
        if (n === courante) return;
        const avant = courante;
        sens = sens || (n > avant ? 1 : -1);
        if (avant >= 0) {
            rideau.classList.remove('go');
            rideau.classList.toggle('retour', sens < 0);
            void rideau.offsetWidth;
            rideau.classList.add('go');
        }
        diapos.forEach(function (d, i) {
            d.classList.toggle('actif', i === n);
            d.classList.toggle('passe', i < n);
        });
        courante = n;
        const d = diapos[n];
        const lect = lecteurs.get(d);
        if (lect) { sens < 0 && avant > n ? lect.fin() : lect.debut(); }

        // Habillage
        const pos = String(n + 1).padStart(2, '0');
        document.getElementById('num').textContent = pos;
        document.getElementById('num-chap').textContent = pos;
        document.getElementById('nom-chap').textContent = d.dataset.chap || '';
        document.getElementById('entete').style.visibility = n === 0 ? 'hidden' : 'visible';
        document.getElementById('progression').parentElement.style.setProperty('--p', n / (total - 1));
        document.getElementById('progression').style.setProperty('--p', n / (total - 1));
        document.getElementById('infos').classList.toggle('clair', d.classList.contains('sombre'));
        history.replaceState(null, '', '#' + (n + 1));

        compteurs(d);
        if (d.id === 'diapo-fin') setTimeout(confettis, 1400);
    }
    document.getElementById('total').textContent = total;

    function suivant() {
        const lect = lecteurs.get(diapos[courante]);
        if (lect && lect.suivant()) return;
        aller(courante + 1, 1);
    }
    function precedent() {
        const lect = lecteurs.get(diapos[courante]);
        if (lect && lect.precedent()) return;
        aller(courante - 1, -1);
    }

    /* ---------- Clavier, télécommande, clic, tactile ---------- */
    document.addEventListener('keydown', function (e) {
        if (zoom.classList.contains('on')) {
            if (['Escape', 'Enter', ' '].includes(e.key)) { fermerZoom(); e.preventDefault(); }
            return;
        }
        switch (e.key) {
            case 'ArrowRight': case 'ArrowDown': case 'PageDown': case ' ': case 'Enter': suivant(); break;
            case 'ArrowLeft': case 'ArrowUp': case 'PageUp': case 'Backspace': precedent(); break;
            case 'Home': aller(0); break;
            case 'End': aller(total - 1); break;
            case 'f': case 'F': plein(); break;
            case 't': case 'T': chrono(); break;
            default: return;
        }
        e.preventDefault();
        document.getElementById('aide').classList.add('cache');
    });
    scene.addEventListener('click', function (e) {
        if (e.target.closest('[data-zoom]')) { ouvrirZoom(e.target.closest('[data-zoom]')); return; }
        if (e.target.closest('.onglet, .vignette, [data-mm]')) return;
        e.clientX < window.innerWidth * .25 ? precedent() : suivant();
    });
    let toucheX = null;
    scene.addEventListener('touchstart', function (e) { toucheX = e.touches[0].clientX; }, { passive: true });
    scene.addEventListener('touchend', function (e) {
        if (toucheX === null) return;
        const dx = e.changedTouches[0].clientX - toucheX;
        if (Math.abs(dx) > 50) { dx < 0 ? suivant() : precedent(); }
        toucheX = null;
    });

    function plein() {
        if (!document.fullscreenElement) document.documentElement.requestFullscreen().catch(function () {});
        else document.exitFullscreen();
    }

    /* ---------- Zoom sur un diagramme ou une capture ---------- */
    function ouvrirZoom(img) {
        const z = zoom.querySelector('img');
        z.src = img.src; z.alt = img.alt;
        z.classList.toggle('haut', img.naturalHeight > img.naturalWidth * 1.3);
        zoom.classList.add('on');
        zoom.scrollTop = 0;
    }
    function fermerZoom() { zoom.classList.remove('on'); }
    zoom.addEventListener('click', fermerZoom);

    /* ---------- Compteurs animés ---------- */
    function compteurs(d) {
        d.querySelectorAll('[data-compteur]').forEach(function (c) {
            const cible = parseInt(c.dataset.compteur, 10) || 0;
            c.textContent = '0';
            const t0 = performance.now() + 1100;
            (function etape(t) {
                const x = Math.max(0, Math.min(1, (t - t0) / 1500));
                c.textContent = Math.round(cible * (1 - Math.pow(1 - x, 3)));
                if (x < 1) requestAnimationFrame(etape);
            })(performance.now());
        });
    }

    /* ---------- Chrono de soutenance (10 minutes) ---------- */
    const chronoEl = document.getElementById('chrono');
    let debutChrono = null, minuteur = null;
    function chrono() {
        if (minuteur) { clearInterval(minuteur); minuteur = null; chronoEl.classList.remove('on', 'alerte'); return; }
        debutChrono = Date.now();
        chronoEl.classList.add('on');
        minuteur = setInterval(function () {
            const s = Math.floor((Date.now() - debutChrono) / 1000);
            chronoEl.lastElementChild.textContent = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
            chronoEl.classList.toggle('alerte', s >= 540);
        }, 250);
    }

    /* ---------- Confettis aux couleurs du Gabon ---------- */
    function confettis() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const toile = document.getElementById('confettis');
        const ctx = toile.getContext('2d');
        toile.width = 1600; toile.height = 900;
        const couleurs = ['#009E60', '#FCD116', '#3A75C4', '#FFFFFF'];
        let p = Array.from({ length: 200 }, function () {
            return { x: 800 + (Math.random() - .5) * 500, y: 620, vx: (Math.random() - .5) * 18, vy: -Math.random() * 19 - 7,
                     t: Math.random() * 10 + 6, r: Math.random() * 3, vr: (Math.random() - .5) * .3,
                     c: couleurs[Math.floor(Math.random() * 4)], v: 1 };
        });
        (function dessiner() {
            ctx.clearRect(0, 0, 1600, 900);
            p.forEach(function (q) {
                q.vy += .35; q.vx *= .985; q.x += q.vx; q.y += q.vy; q.r += q.vr; q.v -= .005;
                ctx.save(); ctx.globalAlpha = Math.max(0, q.v); ctx.translate(q.x, q.y); ctx.rotate(q.r);
                ctx.fillStyle = q.c; ctx.fillRect(-q.t / 2, -q.t / 4, q.t, q.t / 2); ctx.restore();
            });
            p = p.filter(function (q) { return q.v > 0 && q.y < 950; });
            if (p.length && diapos[courante].id === 'diapo-fin') requestAnimationFrame(dessiner);
            else ctx.clearRect(0, 0, 1600, 900);
        })();
    }

    /* ---------- Démarrage (reprend la diapo indiquée dans l'adresse, ex. #8) ---------- */
    const depart = parseInt(location.hash.slice(1), 10);
    aller(isNaN(depart) ? 0 : depart - 1, 1);
})();
</script>
</body>
</html>
