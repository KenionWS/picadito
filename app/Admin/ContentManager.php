<?php

namespace App\Admin;

use App\Games\ContentFingerprint;
use App\Games\GameRegistry;
use App\Games\ValidationResult;
use App\Models\AuditLog;
use App\Models\ContentItem;
use App\Models\GameType;

/** Alta, edición e importación de contenido: valida con el módulo y detecta duplicados por huella. */
class ContentManager
{
    public const STATUSES = ['draft', 'approved', 'scheduled', 'used', 'archived'];

    public function __construct(private GameRegistry $registry, private ContentFingerprint $fingerprints) {}

    /**
     * @return array{0: ValidationResult, 1: ?ContentItem} el item existente si es un duplicado
     */
    public function check(GameType $game, array $payload, ?ContentItem $ignore = null): array
    {
        $validation = $this->registry->get($game->code)->validateContent($payload);
        if (! $validation->passes()) {
            return [$validation, null];
        }

        $duplicate = ContentItem::where('game_type_id', $game->id)
            ->where('fingerprint', $this->fingerprints->for($game->code, $payload))
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))
            ->first();

        return [$validation, $duplicate];
    }

    public function create(GameType $game, array $payload, array $meta, ?int $adminId): ContentItem
    {
        $item = ContentItem::create([
            'game_type_id' => $game->id,
            'payload' => $payload,
            'difficulty' => $meta['difficulty'] ?? 2,
            'tags' => $meta['tags'] ?? null,
            'status' => $meta['status'] ?? 'draft',
            'fingerprint' => $this->fingerprints->for($game->code, $payload),
            'created_by_admin_id' => $adminId,
        ]);
        AuditLog::record('content.created', 'content_item', $item->id, ['game' => $game->code, 'status' => $item->status]);

        return $item;
    }

    public function update(ContentItem $item, array $payload, array $meta): void
    {
        $before = $item->only(['payload', 'difficulty', 'tags']);
        $item->update([
            'payload' => $payload,
            'difficulty' => $meta['difficulty'] ?? $item->difficulty,
            'tags' => $meta['tags'] ?? null,
            'fingerprint' => $this->fingerprints->for($item->gameType->code, $payload),
        ]);
        AuditLog::record('content.updated', 'content_item', $item->id, ['before' => $before, 'after' => $item->only(['payload', 'difficulty', 'tags'])]);
    }

    public function setStatus(ContentItem $item, string $status): void
    {
        $from = $item->status;
        $item->update(['status' => $status]);
        AuditLog::record('content.status', 'content_item', $item->id, ['from' => $from, 'to' => $status]);
    }

    /** Ejemplo de payload para la plantilla CSV y para el formulario vacío. */
    public function example(GameType $game): array
    {
        $seed = require database_path('seeders/data/content.php');

        return $seed[$game->code][0]['payload'] ?? [];
    }

    /**
     * Importa filas de un CSV (ya leídas como arrays asociativos).
     *
     * @return array{created: int, rows: array<int, array{line: int, status: string, message: string}>}
     */
    public function import(GameType $game, array $rows, string $status, ?int $adminId): array
    {
        $created = 0;
        $report = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2; // la 1 es el encabezado
            $meta = [
                'difficulty' => in_array((int) ($row['difficulty'] ?? 2), [1, 2, 3], true) ? (int) ($row['difficulty'] ?? 2) : 2,
                'tags' => trim((string) ($row['tags'] ?? '')) ?: null,
                'status' => $status,
            ];
            unset($row['difficulty'], $row['tags']);

            if (implode('', array_map('trim', $row)) === '') {
                continue; // fila vacía
            }

            $payload = ContentPayload::unflatten($row);
            [$validation, $duplicate] = $this->check($game, $payload);

            if (! $validation->passes()) {
                $report[] = ['line' => $line, 'status' => 'error', 'message' => implode(' ', $validation->errors)];
            } elseif ($duplicate) {
                $report[] = ['line' => $line, 'status' => 'duplicate', 'message' => "Ya existe (#{$duplicate->id})."];
            } else {
                $item = $this->create($game, $payload, $meta, $adminId);
                $created++;
                $report[] = ['line' => $line, 'status' => 'ok', 'message' => "Creado #{$item->id}.".($validation->warnings ? ' Aviso: '.implode(' ', $validation->warnings) : '')];
            }
        }

        return ['created' => $created, 'rows' => $report];
    }

    /**
     * Lee un CSV con encabezado. Detecta "," o ";" (Excel en español guarda con ";") y saca el BOM.
     *
     * @return array<int, array<string,string>>
     */
    public static function readCsv(string $path): array
    {
        $content = file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $header = null;
        $rows = [];
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            if ($header === null) {
                $header = array_map(fn ($h) => trim((string) $h), $cells);

                continue;
            }
            if ($cells === [null]) {
                continue;
            }
            $cells = array_pad(array_slice($cells, 0, count($header)), count($header), '');
            $rows[] = array_combine($header, array_map(fn ($c) => (string) $c, $cells));
        }
        fclose($handle);

        return $rows;
    }

    /** Plantilla CSV del juego: encabezado y una fila de ejemplo, separada con ";" para que Excel la abra bien. */
    public function template(GameType $game): string
    {
        $example = ['difficulty' => '2', 'tags' => 'ejemplo'] + ContentPayload::flatten($this->example($game));

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_keys($example), ';', '"', '');
        fputcsv($handle, array_values($example), ';', '"', '');
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
