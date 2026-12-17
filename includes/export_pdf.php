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

    $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><title>' . pdf_h($titre) . '</title><style>
        @page { margin: 22mm 14mm 18mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #1F2937; }
        .entete { border-bottom: 2px solid #3A3FB0; padding-bottom: 8px; margin-bottom: 14px; }
        .entete h1 { margin: 0 0 4px; font-size: 17pt; color: #1F2366; }
        .entete p { margin: 0; color: #6B7280; font-size: 8pt; }
        h2 { margin: 18px 0 6px; padding-bottom: 3px; font-size: 11pt; color: #3A3FB0; border-bottom: 1px solid #3A3FB0; }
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
        . '<div class="entete"><h1>' . pdf_h($titre) . '</h1>'
        . '<p>' . pdf_h(PDF_INSTITUTION) . ' — Plateforme de consultation publique</p>'
        . '<p>' . pdf_h($genereLe) . ($sousTitre !== '' ? ' · ' . $sousTitre : '') . '</p></div>'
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

    // Pied de page sur chaque page : institution, mention, numéro de page
    $canvas = $dompdf->getCanvas();
    $police = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
    $largeur = $canvas->get_width();
    $y = $canvas->get_height() - 28;
    $gris = [0.42, 0.45, 0.5];
    $canvas->page_text(40, $y, 'MRRI — ' . $titre, $police, 7, $gris);
    if ($mention !== '') {
        $canvas->page_text($largeur / 2 - 40, $y, $mention, $police, 7, $gris);
    }
    $canvas->page_text($largeur - 95, $y, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 7, $gris);

    $dompdf->stream($nomFichier, ['Attachment' => true]);
}
