<?php
/* =========================================================
   GÉNÉRATEUR DE CLASSEUR EXCEL (.xlsx) SANS DÉPENDANCE
   Produit un vrai fichier Office Open XML (styles, cellules
   fusionnées, volets figés, filtres, formules, mise en page
   d'impression) à l'aide de ZipArchive uniquement.

   Les textes sont écrits en « chaînes en ligne » : Excel ne
   les interprète jamais comme des formules (pas d'injection).
   ========================================================= */

if (!class_exists('ClasseurXlsx')) {

    final class ClasseurXlsx
    {
        /** @var FeuilleXlsx[] */
        private array $feuilles = [];
        private array $polices = ['<font><sz val="10"/><name val="Calibri"/><family val="2"/></font>'];
        private array $remplissages = ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>'];
        private array $bordures = ['<border><left/><right/><top/><bottom/><diagonal/></border>'];
        private array $formats = [];
        private array $styles = ['<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'];
        private array $cacheStyles = [];

        public function __construct(private string $auteur = 'MRRI', private string $titre = '')
        {
        }

        public function feuille(string $nom): FeuilleXlsx
        {
            $nom = mb_substr(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $nom), 0, 31);
            return $this->feuilles[] = new FeuilleXlsx($this, $nom, count($this->feuilles));
        }

        /**
         * Retourne l'index d'un style décrit par un tableau :
         * gras, italique, taille, couleur, fond, format, bordure ('fine'|'bas'|'haut'),
         * couleur_bordure, align ('left'|'center'|'right'), valign, wrap, retrait.
         */
        public function style(array $s): int
        {
            if (!$s) {
                return 0;
            }
            ksort($s);
            $cle = serialize($s);
            if (isset($this->cacheStyles[$cle])) {
                return $this->cacheStyles[$cle];
            }

            $police = '<font>' . (!empty($s['gras']) ? '<b/>' : '') . (!empty($s['italique']) ? '<i/>' : '')
                . '<sz val="' . ($s['taille'] ?? 10) . '"/>'
                . (isset($s['couleur']) ? '<color rgb="FF' . $s['couleur'] . '"/>' : '')
                . '<name val="Calibri"/><family val="2"/></font>';
            $idPolice = $this->indexDe($this->polices, $police);

            $idFond = 0;
            if (isset($s['fond'])) {
                $idFond = $this->indexDe($this->remplissages, '<fill><patternFill patternType="solid"><fgColor rgb="FF'
                    . $s['fond'] . '"/><bgColor indexed="64"/></patternFill></fill>');
            }

            $idBordure = 0;
            if (isset($s['bordure'])) {
                $c = '<color rgb="FF' . ($s['couleur_bordure'] ?? 'D9DCE3') . '"/>';
                $trait = static fn(string $cote, ?string $style) => $style ? "<{$cote} style=\"{$style}\">{$c}</{$cote}>" : "<{$cote}/>";
                [$g, $d, $h, $b] = match ($s['bordure']) {
                    'bas' => [null, null, null, 'medium'],
                    'haut' => [null, null, 'medium', null],
                    default => ['thin', 'thin', 'thin', 'thin'],
                };
                $idBordure = $this->indexDe($this->bordures, '<border>' . $trait('left', $g) . $trait('right', $d)
                    . $trait('top', $h) . $trait('bottom', $b) . '<diagonal/></border>');
            }

            $idFormat = 0;
            if (isset($s['format'])) {
                $natifs = ['0' => 1, '0.00' => 2, '#,##0' => 3, '0%' => 9, '0.00%' => 10, '@' => 49];
                if (isset($natifs[$s['format']])) {
                    $idFormat = $natifs[$s['format']];
                } else {
                    $position = array_search($s['format'], $this->formats, true);
                    if ($position === false) {
                        $this->formats[] = $s['format'];
                        $position = count($this->formats) - 1;
                    }
                    $idFormat = 164 + $position;
                }
            }

            $alignement = '';
            if (isset($s['align']) || isset($s['valign']) || !empty($s['wrap']) || isset($s['retrait'])) {
                $alignement = '<alignment'
                    . (isset($s['align']) ? ' horizontal="' . $s['align'] . '"' : '')
                    . ' vertical="' . ($s['valign'] ?? 'center') . '"'
                    . (!empty($s['wrap']) ? ' wrapText="1"' : '')
                    . (isset($s['retrait']) ? ' indent="' . (int) $s['retrait'] . '"' : '')
                    . '/>';
            }

            $this->styles[] = '<xf numFmtId="' . $idFormat . '" fontId="' . $idPolice . '" fillId="' . $idFond
                . '" borderId="' . $idBordure . '" xfId="0"'
                . ($idFormat ? ' applyNumberFormat="1"' : '') . ($idPolice ? ' applyFont="1"' : '')
                . ($idFond ? ' applyFill="1"' : '') . ($idBordure ? ' applyBorder="1"' : '')
                . ($alignement ? ' applyAlignment="1">' . $alignement . '</xf>' : '/>');

            return $this->cacheStyles[$cle] = count($this->styles) - 1;
        }

        private function indexDe(array &$liste, string $xml): int
        {
            $position = array_search($xml, $liste, true);
            if ($position === false) {
                $liste[] = $xml;
                $position = count($liste) - 1;
            }
            return $position;
        }

        /** Construit le fichier et l'envoie au navigateur. */
        public function envoyer(string $nomFichier): void
        {
            $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
            $this->enregistrer($chemin);

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
            header('Content-Length: ' . filesize($chemin));
            header('Cache-Control: no-store, max-age=0');
            readfile($chemin);
            unlink($chemin);
        }

        public function enregistrer(string $chemin): void
        {
            $zip = new ZipArchive();
            if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Impossible de créer le classeur Excel.');
            }

            $types = '';
            $relations = '';
            $listeFeuilles = '';
            $nomsDefinis = '';
            foreach ($this->feuilles as $i => $feuille) {
                $n = $i + 1;
                $zip->addFromString("xl/worksheets/sheet{$n}.xml", $feuille->xml());
                $types .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $relations .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
                $listeFeuilles .= '<sheet name="' . self::xml($feuille->nom) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
                $nomsDefinis .= $feuille->nomsDefinis();
            }
            $nb = count($this->feuilles);

            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
                . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
                . $types . '</Types>');

            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
                . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
                . '</Relationships>');

            $maintenant = gmdate('Y-m-d\TH:i:s\Z');
            $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
                . '<dc:title>' . self::xml($this->titre) . '</dc:title>'
                . '<dc:creator>' . self::xml($this->auteur) . '</dc:creator>'
                . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $maintenant . '</dcterms:created>'
                . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $maintenant . '</dcterms:modified>'
                . '</cp:coreProperties>');

            $zip->addFromString('docProps/app.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
                . '<Application>Microsoft Excel</Application><Company>' . self::xml($this->auteur) . '</Company></Properties>');

            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relations
                . '<Relationship Id="rId' . ($nb + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>');

            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<bookViews><workbookView activeTab="0"/></bookViews>'
                . '<sheets>' . $listeFeuilles . '</sheets>'
                . ($nomsDefinis ? '<definedNames>' . $nomsDefinis . '</definedNames>' : '')
                . '<calcPr calcId="191029" fullCalcOnLoad="1"/>'
                . '</workbook>');

            $formats = '';
            foreach ($this->formats as $i => $code) {
                $formats .= '<numFmt numFmtId="' . (164 + $i) . '" formatCode="' . self::xml($code) . '"/>';
            }
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . ($formats ? '<numFmts count="' . count($this->formats) . '">' . $formats . '</numFmts>' : '')
                . '<fonts count="' . count($this->polices) . '">' . implode('', $this->polices) . '</fonts>'
                . '<fills count="' . count($this->remplissages) . '">' . implode('', $this->remplissages) . '</fills>'
                . '<borders count="' . count($this->bordures) . '">' . implode('', $this->bordures) . '</borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="' . count($this->styles) . '">' . implode('', $this->styles) . '</cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>');

            $zip->close();
        }

        public static function xml(string $texte): string
        {
            // Retire les caractères de contrôle interdits en XML
            $texte = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $texte) ?? '';
            return htmlspecialchars($texte, ENT_QUOTES | ENT_XML1, 'UTF-8');
        }

        public static function colonne(int $index): string
        {
            $lettres = '';
            for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
                $lettres = chr(65 + ($index - 1) % 26) . $lettres;
            }
            return $lettres;
        }

        /** Convertit une date en numéro de série Excel (jours depuis le 30/12/1899). */
        public static function dateExcel(DateTimeInterface $date): float
        {
            $origine = new DateTimeImmutable('1899-12-30 00:00:00', $date->getTimezone());
            $jours = (int) $origine->diff($date)->format('%r%a');
            $secondes = (int) $date->format('H') * 3600 + (int) $date->format('i') * 60 + (int) $date->format('s');
            return $jours + $secondes / 86400;
        }
    }

    final class FeuilleXlsx
    {
        private array $lignes = [];
        private array $hauteurs = [];
        private array $largeurs = [];
        private array $fusions = [];
        private ?string $volet = null;
        private ?string $filtre = null;
        private ?array $lignesTitresImpression = null;
        private bool $paysage = false;
        private string $piedDePage = '';
        private string $enTete = '';

        public function __construct(private ClasseurXlsx $classeur, public readonly string $nom, private int $position)
        {
        }

        /** Numéro (1-based) de la prochaine ligne écrite. */
        public function prochaineLigne(): int
        {
            return count($this->lignes) + 1;
        }

        /**
         * Ajoute une ligne. Chaque cellule est soit une valeur brute (string, int, float,
         * DateTimeInterface, null), soit ['v' => valeur, 'f' => formule sans '=', 's' => style].
         * $styleParDefaut s'applique aux cellules qui n'ont pas de style propre.
         */
        public function ligne(array $cellules = [], array $styleParDefaut = [], ?float $hauteur = null): int
        {
            $this->lignes[] = ['cellules' => $cellules, 'style' => $styleParDefaut];
            $numero = count($this->lignes);
            if ($hauteur !== null) {
                $this->hauteurs[$numero] = $hauteur;
            }
            return $numero;
        }

        public function largeurs(array $largeurs): self
        {
            $this->largeurs = $largeurs;
            return $this;
        }

        public function fusionner(string $plage): self
        {
            $this->fusions[] = $plage;
            return $this;
        }

        public function figer(string $cellule): self
        {
            $this->volet = $cellule;
            return $this;
        }

        public function filtrer(string $plage): self
        {
            $this->filtre = $plage;
            return $this;
        }

        public function repeterLignesImpression(int $de, int $a): self
        {
            $this->lignesTitresImpression = [$de, $a];
            return $this;
        }

        public function miseEnPage(bool $paysage, string $enTete = '', string $piedDePage = ''): self
        {
            $this->paysage = $paysage;
            $this->enTete = $enTete;
            $this->piedDePage = $piedDePage;
            return $this;
        }

        public function nomsDefinis(): string
        {
            $nomFeuille = "'" . str_replace("'", "''", $this->nom) . "'";
            $xml = '';
            if ($this->filtre) {
                $plage = preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $this->filtre);
                $xml .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $this->position . '" hidden="1">'
                    . ClasseurXlsx::xml($nomFeuille . '!' . $plage) . '</definedName>';
            }
            if ($this->lignesTitresImpression) {
                [$de, $a] = $this->lignesTitresImpression;
                $xml .= '<definedName name="_xlnm.Print_Titles" localSheetId="' . $this->position . '">'
                    . ClasseurXlsx::xml($nomFeuille . '!$' . $de . ':$' . $a) . '</definedName>';
            }
            return $xml;
        }

        public function xml(): string
        {
            $donnees = '';
            foreach ($this->lignes as $i => $ligne) {
                $numero = $i + 1;
                $donnees .= '<row r="' . $numero . '"'
                    . (isset($this->hauteurs[$numero]) ? ' ht="' . $this->hauteurs[$numero] . '" customHeight="1"' : '') . '>';
                foreach (array_values($ligne['cellules']) as $c => $cellule) {
                    $donnees .= $this->cellule(ClasseurXlsx::colonne($c) . $numero, $cellule, $ligne['style']);
                }
                $donnees .= '</row>';
            }

            $vue = '<sheetView workbookViewId="0"' . ($this->position === 0 ? ' tabSelected="1"' : '') . ' showGridLines="0" zoomScale="100">';
            if ($this->volet && preg_match('/^([A-Z]+)(\d+)$/', $this->volet, $m)) {
                $colonnes = 0;
                foreach (str_split($m[1]) as $lettre) {
                    $colonnes = $colonnes * 26 + ord($lettre) - 64;
                }
                $colonnes--;
                $lignes = (int) $m[2] - 1;
                $volet = $colonnes && $lignes ? 'bottomRight' : ($lignes ? 'bottomLeft' : 'topRight');
                $vue .= '<pane' . ($colonnes ? ' xSplit="' . $colonnes . '"' : '') . ($lignes ? ' ySplit="' . $lignes . '"' : '')
                    . ' topLeftCell="' . $this->volet . '" activePane="' . $volet . '" state="frozen"/>'
                    . '<selection pane="' . $volet . '" activeCell="' . $this->volet . '" sqref="' . $this->volet . '"/>';
            }
            $vue .= '</sheetView>';

            $colonnes = '';
            foreach ($this->largeurs as $i => $largeur) {
                $colonnes .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $largeur . '" customWidth="1"/>';
            }

            $fusions = '';
            if ($this->fusions) {
                $fusions = '<mergeCells count="' . count($this->fusions) . '">';
                foreach ($this->fusions as $plage) {
                    $fusions .= '<mergeCell ref="' . $plage . '"/>';
                }
                $fusions .= '</mergeCells>';
            }

            $piedEnTete = '';
            if ($this->enTete || $this->piedDePage) {
                $piedEnTete = '<headerFooter>'
                    . ($this->enTete ? '<oddHeader>' . ClasseurXlsx::xml($this->enTete) . '</oddHeader>' : '')
                    . ($this->piedDePage ? '<oddFooter>' . ClasseurXlsx::xml($this->piedDePage) . '</oddFooter>' : '')
                    . '</headerFooter>';
            }

            return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheetPr' . ($this->filtre ? ' filterMode="0"' : '') . '><pageSetUpPr fitToPage="1"/></sheetPr>'
                . '<sheetViews>' . $vue . '</sheetViews>'
                . '<sheetFormatPr defaultRowHeight="15"/>'
                . ($colonnes ? '<cols>' . $colonnes . '</cols>' : '')
                . '<sheetData>' . $donnees . '</sheetData>'
                . ($this->filtre ? '<autoFilter ref="' . $this->filtre . '"/>' : '')
                . $fusions
                . '<printOptions horizontalCentered="1"/>'
                . '<pageMargins left="0.4" right="0.4" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
                . '<pageSetup paperSize="9" orientation="' . ($this->paysage ? 'landscape' : 'portrait') . '" fitToWidth="1" fitToHeight="0"/>'
                . $piedEnTete
                . '</worksheet>';
        }

        private function cellule(string $ref, mixed $cellule, array $styleParDefaut): string
        {
            $formule = null;
            $style = $styleParDefaut;
            $valeur = $cellule;
            if (is_array($cellule)) {
                $valeur = $cellule['v'] ?? null;
                $formule = $cellule['f'] ?? null;
                $style = $cellule['s'] ?? $styleParDefaut;
            }
            if ($valeur instanceof DateTimeInterface && !isset($style['format'])) {
                $style['format'] = 'dd/mm/yyyy';
            }
            $s = $this->classeur->style($style);
            $attrStyle = $s ? ' s="' . $s . '"' : '';

            if ($formule !== null) {
                return '<c r="' . $ref . '"' . $attrStyle . '><f>' . ClasseurXlsx::xml($formule) . '</f></c>';
            }
            if ($valeur === null || $valeur === '') {
                return $s ? '<c r="' . $ref . '"' . $attrStyle . '/>' : '';
            }
            if ($valeur instanceof DateTimeInterface) {
                return '<c r="' . $ref . '"' . $attrStyle . '><v>' . ClasseurXlsx::dateExcel($valeur) . '</v></c>';
            }
            if (is_int($valeur) || is_float($valeur)) {
                return '<c r="' . $ref . '"' . $attrStyle . '><v>' . $valeur . '</v></c>';
            }
            return '<c r="' . $ref . '"' . $attrStyle . ' t="inlineStr"><is><t xml:space="preserve">'
                . ClasseurXlsx::xml((string) $valeur) . '</t></is></c>';
        }
    }
}
