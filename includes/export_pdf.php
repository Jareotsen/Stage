<?php
/*
 * Export PDF des rapports (statistiques, journal d'audit) avec Dompdf.
 * Chaque page construit le corps HTML du rapport ; ce fichier ajoute l'en-tête
 * commun, la mise en forme et la numérotation des pages, puis envoie le PDF.
 *
 * Dompdf comprend un sous-ensemble de CSS : tableaux et styles simples (pas de flex ni de grid).
 */
use Dompdf\Dompdf;
use Dompdf\Options;

const PDF_INSTITUTION = 'Ministère de la Réforme et des Relations avec les Institutions';
const PDF_ADRESSE = '102 impasse Jean-Rémi AYOUNE, Batterie IV ; Site : reformes-institutions.gouv.ga';

// Échappement pour le HTML du rapport
function pdf_h($valeur): string
{
    return htmlspecialchars((string) ($valeur ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * @param string $titre      titre du rapport (en-tête et propriétés du PDF)
 * @param string $sousTitre  ligne d'information sous le titre (filtres, auteur…), déjà échappée
 * @param string $corps      HTML du rapport, déjà échappé
 * @param string $nomFichier nom du fichier téléchargé
 * @param bool   $paysage    orientation paysage (tableaux larges)
 * @param string $mention    texte centré en pied de page (ex. « confidentiel »)
 */
function envoyer_pdf(string $titre, string $sousTitre, string $corps, string $nomFichier, bool $paysage = false, string $mention = ''): void
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        http_response_code(500);
        exit('Export PDF indisponible : dépendances non installées (composer install).');
    }
    require_once $autoload;

    // Les gros rapports demandent plus de temps et de mémoire que les pages ordinaires
    @set_time_limit(120);
    @ini_set('memory_limit', '512M');

    $genereLe = 'Généré le ' . date('d/m/Y') . ' à ' . date('H\hi');

    // Armoiries (drapeau et sceau de la République gabonaise) de l'en-tête officiel
    $sceau = dirname(__DIR__) . '/publique/image/sceau.png';
    $imageSceau = is_file($sceau)
        ? '<img src="' . pdf_h($sceau) . '" alt="République gabonaise" style="width:150px;">'
        : '';

    // En-tête officiel du ministère (première page) : bloc administratif à gauche, armoiries à droite
    $enteteOfficiel = '<table class="lettre"><tr>'
        . '<td class="lettre-bloc">'
        . '<div class="gras">MINISTERE DE LA REFORME ET DES<br>RELATIONS AVEC LES INSTITUTIONS</div>'
        . '<div>------------</div>'
        . '<div class="gras">SECRETARIAT GENERAL</div>'
        . '<div>------------</div>'
        . '<div>PLATEFORME DE CONSULTATION PUBLIQUE</div>'
        . '<div class="lettre-numero">N°_______________MRRI/SAMARI/DCSI</div>'
        . '</td>'
        . '<td class="lettre-armoiries">' . $imageSceau . '</td>'
        . '</tr></table>'
        . '<p class="lettre-date">' . pdf_h($genereLe) . '</p>';

    $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>' . pdf_h($titre) . '</title><style>
        @page { margin: 16mm 14mm 24mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #1F2937; }
        table.lettre { width: 100%; margin: 0; }
        table.lettre td { border: 0; padding: 0; background: none; vertical-align: top; }
        .lettre-bloc { width: 45%; text-align: center; font-family: "Times New Roman", Times, serif; font-size: 9.5pt; line-height: 1.35; color: #000; }
        .lettre-numero { margin-top: 10px; }
        .lettre-armoiries { text-align: right; }
        .lettre-date { margin: 22px 0 0 30px; font-family: "Times New Roman", Times, serif; font-size: 13pt; color: #000; }
        .entete { margin: 34px 0 14px; padding-bottom: 6px; border-bottom: 1.5px solid #3A3FB0; }
        .entete h1 { margin: 0 0 8px; text-align: center; font-family: "Times New Roman", Times, serif; font-size: 18pt; font-weight: normal; color: #000; }
        .entete p { margin: 0; color: #6B7280; font-size: 7.5pt; font-family: "Times New Roman", Times, serif; }
        h2 { margin: 18px 0 6px; padding-bottom: 3px; font-family: "Times New Roman", Times, serif; font-size: 13pt; font-weight: normal; color: #3A3FB0; border-bottom: 1px solid #3A3FB0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background: #3A3FB0; color: #fff; font-weight: bold; padding: 5px 6px; text-align: left; font-size: 8pt; border: 1px solid #3A3FB0; }
        td { padding: 4px 6px; border: 1px solid #D7DAE8; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #F4F5FB; }
        tr.total td { background: #E3E5F5; font-weight: bold; border-top: 1.5px solid #3A3FB0; }
        .d { text-align: right; }
        .c { text-align: center; }
        .gras { font-weight: bold; }
        .muet { color: #6B7280; }
        .petit { font-size: 7.5pt; }
        .vert { color: #1E7B45; font-weight: bold; }
        .rouge { color: #B42318; font-weight: bold; }
        .note { margin-top: 4px; color: #6B7280; font-size: 7.5pt; font-style: italic; }
        .kpis td { width: 20%; text-align: center; padding: 8px 4px; background: #F4F5FB; border: 1px solid #D7DAE8; }
        .kpis .val { font-size: 15pt; font-weight: bold; color: #1F2366; }
        .kpis .lib { font-size: 7.5pt; color: #6B7280; }
        .barre { height: 7px; background: #3A3FB0; }
        .saut { page-break-before: always; }
    </style></head><body>'
        . $enteteOfficiel
        . '<div class="entete"><h1>' . pdf_h($titre) . '</h1>'
        . '<p>' . pdf_h(PDF_INSTITUTION) . ($sousTitre !== '' ? ' · ' . $sousTitre : '') . '</p></div>'
        . $corps
        . '</body></html>';

    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isRemoteEnabled', false);      // aucune ressource externe
    $options->set('isPhpEnabled', false);
    $options->set('chroot', dirname(__DIR__));

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', $paysage ? 'landscape' : 'portrait');
    $dompdf->addInfo('Title', $titre);
    $dompdf->addInfo('Author', PDF_INSTITUTION);
    $dompdf->render();

    // Pied de page officiel sur chaque page : filet, coordonnées du ministère
    // centrées en italique, mention éventuelle et numéro de page
    $canvas = $dompdf->getCanvas();
    $metriques = $dompdf->getFontMetrics();
    $italique = $metriques->getFont('times', 'italic');
    $police = $metriques->getFont('times');
    $largeur = $canvas->get_width();
    $hauteur = $canvas->get_height();
    $noir = [0, 0, 0];
    $gris = [0.42, 0.45, 0.5];
    $marge = 40;

    $canvas->page_line($marge, $hauteur - 52, $largeur - $marge, $hauteur - 52, $noir, 0.8);
    foreach ([
        [PDF_INSTITUTION, $hauteur - 46],
        [PDF_ADRESSE, $hauteur - 36],
    ] as [$texte, $y]) {
        $x = ($largeur - $metriques->getTextWidth($texte, $italique, 7.5)) / 2;
        $canvas->page_text($x, $y, $texte, $italique, 7.5, $noir);
    }
    if ($mention !== '') {
        $canvas->page_text($marge, $hauteur - 24, $mention, $police, 7, $gris);
    }
    $canvas->page_text($largeur - $marge - 50, $hauteur - 24, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 7, $gris);

    $dompdf->stream($nomFichier, ['Attachment' => true]);
}
