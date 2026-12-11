<?php

declare(strict_types=1);

function contratE(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function contratMontant(string $valeur): string
{
    [$entier, $fraction] = array_pad(explode('.', $valeur, 2), 2, '00');
    return number_format((int) $entier, 0, ',', ' ') . ','
        . str_pad($fraction, 2, '0') . ' DH';
}

function genererContratPdf(array $donnees, string $reference, string $dateGeneration): string
{
    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isPhpEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');

    ob_start();
    try {
        require __DIR__ . '/views/contrat-pdf.php';
        $html = ob_get_clean();
    } catch (Throwable $erreur) {
        ob_end_clean();
        throw $erreur;
    }

    $pdf = new Dompdf\Dompdf($options);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    $police = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
    $pdf->getCanvas()->page_text(435, 810, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 8, [0.4, 0.4, 0.4]);

    return $pdf->output();
}
