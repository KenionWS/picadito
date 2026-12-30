<?php

namespace App\Admin;

/**
 * Convierte lo que llega del formulario o del CSV en el payload que espera cada módulo, y al revés.
 *
 * Convenciones (iguales para todos los juegos):
 * - Listas de textos (aliases, clues, hints, words, facts): en el CSV van en una celda separadas con "|";
 *   los alias en el formulario van uno por línea.
 * - Listas de objetos (items, products, groups, rounds): en el CSV van como columnas con índice, ej. items.0.label.
 * - value, price_ars, level y lie se guardan como números; los textos opcionales vacíos se sacan.
 */
class ContentPayload
{
    /** Claves que son listas de textos. */
    public const TEXT_LISTS = ['aliases', 'clues', 'hints', 'words', 'facts'];

    private const NUMERIC = ['value', 'price_ars', 'level', 'lie'];

    /** Opcionales: si vienen vacíos no se guardan. */
    private const OPTIONAL = ['hint', 'image_url', 'secret', 'trap_note', 'direction', 'value_display', 'detail', 'aliases'];

    public static function normalize(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (in_array($key, self::TEXT_LISTS, true)) {
                $value = self::textList($value);
                if ($key === 'aliases' && $value === []) {
                    continue;
                }
            } elseif (is_array($value)) {
                $value = array_is_list($value) || self::numericKeys($value)
                    ? array_values(array_map(fn ($v) => is_array($v) ? self::normalize($v) : self::scalar((string) $key, $v), $value))
                    : self::normalize($value);
            } else {
                $value = self::scalar((string) $key, $value);
            }

            if (in_array($key, self::OPTIONAL, true) && ($value === null || $value === '')) {
                continue;
            }

            $out[$key] = $value;
        }

        return $out;
    }

    /** Payload → columnas planas para el CSV (claves con puntos). */
    public static function flatten(array $payload, string $prefix = ''): array
    {
        $out = [];
        foreach ($payload as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value) && in_array($key, self::TEXT_LISTS, true)) {
                $out[$path] = implode(' | ', $value);
            } elseif (is_array($value)) {
                $out += self::flatten($value, $path);
            } else {
                $out[$path] = $value === null ? '' : (string) $value;
            }
        }

        return $out;
    }

    /** Columnas planas del CSV → payload normalizado. */
    public static function unflatten(array $row): array
    {
        $data = [];
        foreach ($row as $path => $value) {
            $ref = &$data;
            foreach (explode('.', (string) $path) as $segment) {
                $segment = ctype_digit($segment) ? (int) $segment : $segment;
                $ref[$segment] ??= [];
                $ref = &$ref[$segment];
            }
            $ref = $value;
            unset($ref);
        }

        return self::normalize(self::sortLists($data));
    }

    private static function textList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\s*[|\r\n]+\s*/', $value);
        }

        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) $value), fn ($v) => $v !== ''));
    }

    private static function scalar(string $key, mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $value = trim($value);

        if (in_array($key, self::NUMERIC, true) && $value !== '') {
            $number = str_replace(',', '.', preg_replace('/[\s$]|\.(?=\d{3}(\D|$))/', '', $value));

            return is_numeric($number) ? $number + 0 : $value;
        }

        return $value === '' ? null : $value;
    }

    private static function numericKeys(array $value): bool
    {
        return $value !== [] && array_filter(array_keys($value), 'is_int') === array_keys($value);
    }

    /** Ordena por índice las listas que vienen del CSV (items.1 antes que items.0, etc.). */
    private static function sortLists(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if (self::numericKeys($value)) {
                    ksort($value);
                }
                $data[$key] = self::sortLists($value);
            }
        }

        return $data;
    }
}
