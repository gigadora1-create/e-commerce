<?php

namespace App\Services\Precintos;

use App\Models\PrecintoMovement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class PrecintoActaService
{
    public function generate(Collection $movements): array
    {
        $movements->each(fn (PrecintoMovement $movement) => $movement->loadMissing([
            'precinto.product',
            'customer:customer_id,name',
            'destinationCity:city_id,city_name',
        ]));

        $first = $movements->firstOrFail();
        $template = public_path('docs/ACTA ENTREGA PRECINTOS V2.docx');
        if (!is_file($template)) {
            throw new \RuntimeException('No se encontró la plantilla del acta de entrega.');
        }

        $relativePath = 'precintos/actas/acta_precintos_' . $first->id . '_' . now()->format('YmdHis') . '.docx';
        $absolutePath = Storage::disk('public')->path($relativePath);
        if (!is_dir(dirname($absolutePath))) {
            mkdir(dirname($absolutePath), 0775, true);
        }
        copy($template, $absolutePath);

        $zip = new ZipArchive();
        if ($zip->open($absolutePath) !== true) {
            throw new \RuntimeException('No se pudo abrir la plantilla del acta.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = true;
        $dom->loadXML($xml);
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphs = $xpath->query('//w:body/w:p');
        $this->setRunText($paragraphs->item(0), 2, ' (' . $this->recipient($first) . ')');
        $this->setRunText($paragraphs->item(1), 0, 'Solicitante: ' . ($first->requester_name ?: '-'));
        $this->setRunText($paragraphs->item(1), 1, 'Fecha: ' . ($first->date?->format('d/m/Y') ?: now()->format('d/m/Y')));
        $this->setRunText($paragraphs->item(1), 2, ' ');
        $this->setRunText($paragraphs->item(1), 3, ' ');
        $this->setRunText($paragraphs->item(1), 4, ' ');
        $this->setRunText($paragraphs->item(3), 0, 'Total Precintos: ' . $movements->count());

        $table = $xpath->query('//w:body/w:tbl')->item(0);
        $rows = $xpath->query('./w:tr', $table);
        while ($rows->length - 1 < $movements->count()) {
            $table->appendChild($rows->item($rows->length - 1)->cloneNode(true));
            $rows = $xpath->query('./w:tr', $table);
        }

        foreach ($movements->values() as $index => $movement) {
            $row = $rows->item($index + 1);
            $cells = $xpath->query('./w:tc', $row);
            $this->setCellText($xpath, $cells->item(0), $this->recipient($movement));
            $this->setCellText($xpath, $cells->item(1), $movement->precinto?->product?->description ?: $movement->precinto?->product?->code ?: '-');
            $this->setCellText($xpath, $cells->item(2), $movement->precinto?->serial ?: '-');
        }

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();

        $fileName = 'acta_entrega_precintos_' . $first->id . '.docx';
        $pdfRelativePath = 'precintos/actas/acta_precintos_' . $first->id . '_' . now()->format('YmdHis') . '.pdf';
        $pdfAbsolutePath = Storage::disk('public')->path($pdfRelativePath);
        Pdf::loadView('precintos.acta_pdf', [
            'movements' => $movements,
            'recipient' => $this->recipient($first),
            'requester' => $first->requester_name ?: '-',
            'date' => $first->date?->format('d/m/Y') ?: now()->format('d/m/Y'),
        ])->setPaper('letter')->save($pdfAbsolutePath);
        $pdfFileName = 'acta_entrega_precintos_' . $first->id . '.pdf';
        $movements->each(fn (PrecintoMovement $movement) => $movement->update([
            'acta_file_path' => $relativePath,
            'acta_file_name' => $fileName,
            'acta_pdf_file_path' => $pdfRelativePath,
            'acta_pdf_file_name' => $pdfFileName,
        ]));

        return ['path' => $relativePath, 'name' => $fileName, 'pdf_path' => $pdfRelativePath, 'pdf_name' => $pdfFileName];
    }

    private function recipient(PrecintoMovement $movement): string
    {
        return match ($movement->role) {
            PrecintoMovement::ROLE_REGIONAL => $movement->destinationCity?->city_name ?: '-',
            PrecintoMovement::ROLE_PLATE => $movement->vehicle_plate ?: '-',
            default => $movement->customer?->name ?: '-',
        };
    }

    private function setRunText(?\DOMNode $paragraph, int $runIndex, string $text): void
    {
        if (!$paragraph) return;
        $runs = (new \DOMXPath($paragraph->ownerDocument));
        $runs->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $run = $runs->query('./w:r', $paragraph)->item($runIndex);
        if (!$run) return;
        $texts = $runs->query('.//w:t', $run);
        if ($texts->length === 0) {
            $textNode = $paragraph->ownerDocument->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
            $run->appendChild($textNode);
        } else {
            $textNode = $texts->item(0);
        }
        while ($texts->length > 1) {
            $run->removeChild($texts->item($texts->length - 1));
            $texts = $runs->query('.//w:t', $run);
        }
        $textNode->nodeValue = $text;
        $textNode->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
    }

    private function setCellText(\DOMXPath $xpath, ?\DOMNode $cell, string $text): void
    {
        if (!$cell) return;
        $paragraph = $xpath->query('./w:p', $cell)->item(0);
        if (!$paragraph) return;
        foreach (iterator_to_array($xpath->query('./w:r', $paragraph)) as $run) {
            $paragraph->removeChild($run);
        }
        $document = $paragraph->ownerDocument;
        $run = $document->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:r');
        $textNode = $document->createElementNS('http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'w:t');
        $textNode->nodeValue = $text;
        $textNode->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        $run->appendChild($textNode);
        $paragraph->appendChild($run);
    }
}
