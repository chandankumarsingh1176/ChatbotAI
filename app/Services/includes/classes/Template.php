<?php
declare(strict_types=1);

/**
 * {{placeholder}} rendering for FAQ answers. Syntax: {{name}}, {{ Full Name }}, {{name|there}} (fallback text).
 * Unknown placeholders render as an empty string, never as raw "{{...}}".
 */
final class Template
{
    /** Old placeholder spellings that still exist in stored answers. */
    private const ALIASES = [
        'full_name'       => 'name',
        'selected_course' => 'course',
        'mobile'          => 'phone',
    ];

    /** @param array<string,mixed> $vars */
    public static function render(string $text, array $vars): string
    {
        if (!str_contains($text, '{{')) {
            return $text;
        }
        return (string) preg_replace_callback('/\{\{\s*([^{}|]+?)\s*(?:\|([^{}]*))?\}\}/u', static function (array $m) use ($vars): string {
            $key = self::key($m[1]);
            $value = isset($vars[$key]) ? trim((string) $vars[$key]) : '';
            if ($value === '' && isset($m[2])) {
                return trim($m[2]);
            }
            return $value;
        }, $text);
    }

    public static function key(string $raw): string
    {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($raw)), '_');
        return self::ALIASES[$key] ?? $key;
    }

    /**
     * Variables every answer can use, independent of the visitor.
     * @param array<string,mixed> $tenant
     * @return array<string,string>
     */
    public static function builtins(array $tenant): array
    {
        $id = (int) $tenant['id'];
        $s = Settings::all($id);
        $zone = self::zone($s['timezone']);
        $now = new DateTimeImmutable('now', $zone);
        $start = $s['office_hours_start'];
        $end = $s['office_hours_end'];
        $time = $now->format('H:i');
        $open = $start !== '' && $end !== '' && $start <= $end && $time >= $start && $time < $end;

        return [
            'site_name'     => $s['site_name'] !== '' ? $s['site_name'] : (string) $tenant['name'],
            'support_email' => $s['support_email'],
            'today'         => $now->format('d M Y'),
            'office_hours'  => $start . ' - ' . $end . ' (' . $zone->getName() . ')',
            'office_status' => $open ? 'online now' : 'currently offline',
        ];
    }

    private static function zone(string $name): DateTimeZone
    {
        try {
            return new DateTimeZone($name !== '' ? $name : 'UTC');
        } catch (Exception) {
            return new DateTimeZone('UTC');
        }
    }
}
