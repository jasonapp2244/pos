<?php

namespace App\Calculators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises a calculator config submitted from the admin editor.
 * Rules are derived from Definitions::schema(), plus the cross-field checks the
 * calculator maths depends on (ordered tiers, unique keys, a 0% retention row …).
 */
class ConfigValidator
{
    /**
     * @param  array  $input  ['title' => ..., 'is_active' => ..., 'config' => [...]]
     * @return array{title:string,is_active:bool,config:array}
     *
     * @throws ValidationException
     */
    public static function validate(string $key, array $input): array
    {
        $schema = Definitions::schema($key);
        $defaults = Definitions::defaults($key);

        $rules = [
            'title' => ['required', 'string', 'max:150'],
            'is_active' => ['nullable', 'boolean'],
        ];
        $attributes = ['title' => 'Title'];

        foreach ($schema as $section) {
            if (! empty($section['texts'])) {
                foreach (array_keys($defaults['texts']) as $t) {
                    $rules["config.texts.$t"] = ['nullable', 'string', 'max:2000'];
                    $attributes["config.texts.$t"] = "text \"$t\"";
                }

                continue;
            }
            if (! empty($section['repeater'])) {
                $r = $section['repeater'];
                $rules["config.$r"] = ['required', 'array', 'min:'.$section['min'], 'max:'.$section['max']];
                $attributes["config.$r"] = $section['title'];
                foreach ($section['columns'] as $col) {
                    $rules["config.$r.*.{$col['key']}"] = self::fieldRules($col, false);
                    $attributes["config.$r.*.{$col['key']}"] = $section['title'].' → '.$col['label'];
                }

                continue;
            }
            $prefix = ! empty($section['example']) ? 'config.example.' : 'config.';
            foreach ($section['fields'] as $field) {
                $rules[$prefix.$field['key']] = self::fieldRules($field, ! empty($section['example']));
                $attributes[$prefix.$field['key']] = $field['label'];
            }
        }

        $validator = Validator::make($input, $rules, [], $attributes);
        $validator->after(fn ($v) => self::crossChecks($key, $v->getData(), $v));
        $data = $validator->validate();

        return [
            'title' => $data['title'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'config' => self::normalise($schema, $defaults, $input['config'] ?? []),
        ];
    }

    private static function fieldRules(array $field, bool $optional): array
    {
        $required = $optional ? 'nullable' : (($field['required'] ?? true) ? 'required' : 'nullable');

        return match ($field['type']) {
            'number' => [$required, 'numeric', 'min:'.$field['min'], 'max:'.$field['max'], ...(! empty($field['integer']) ? ['integer'] : [])],
            'checkbox' => ['nullable', 'boolean'],
            'select' => ['required', Rule::in($field['options'])],
            'month' => [$optional ? 'nullable' : 'required', 'date_format:Y-m'],
            'text' => [$required, 'string', 'max:'.$field['max'], ...($field['key'] === 'key' ? ['regex:/^[a-z0-9_]+$/'] : [])],
            default => [$required, 'string', 'max:'.($field['max'] ?? 2000)],
        };
    }

    private static function crossChecks(string $key, array $data, \Illuminate\Validation\Validator $v): void
    {
        $c = $data['config'] ?? [];

        $tiers = array_values($c['tiers'] ?? []);
        if ($tiers) {
            if ((float) ($tiers[0]['min_pct'] ?? -1) !== 0.0) {
                $v->errors()->add('config.tiers', 'The first commission tier must start at 0%.');
            }
            for ($i = 1; $i < count($tiers); $i++) {
                if ((float) ($tiers[$i]['min_pct'] ?? 0) <= (float) ($tiers[$i - 1]['min_pct'] ?? 0)) {
                    $v->errors()->add('config.tiers', 'Commission tiers must go up in % from one row to the next.');
                    break;
                }
            }
        }

        $designations = array_values($c['designations'] ?? []);
        $keys = array_map(fn ($d) => (string) ($d['key'] ?? ''), $designations);
        if (count($keys) !== count(array_unique($keys))) {
            $v->errors()->add('config.designations', 'Each designation needs a unique key.');
        }

        $exampleKey = $c['example']['designation'] ?? null;
        if ($exampleKey !== null && $exampleKey !== '' && ! in_array($exampleKey, $keys, true)) {
            $v->errors()->add('config.example.designation', 'The example designation key must match one of the designations.');
        }

        foreach (['past' => 'Earlier months', 'leases' => 'Lease deals'] as $field => $label) {
            $raw = trim((string) ($c['example'][$field] ?? ''));
            if ($raw === '') {
                continue;
            }
            $pattern = $field === 'leases' && $key === 'closer' ? '/^\d+(\.\d+)?\*?$/' : '/^\d+(\.\d+)?$/';
            foreach (array_map('trim', explode(',', $raw)) as $part) {
                if (! preg_match($pattern, $part)) {
                    $v->errors()->add("config.example.$field", "$label: \"$part\" is not a valid amount.");
                    break;
                }
            }
        }

        if ($key === 'leadgen') {
            foreach ($designations as $i => $d) {
                if (isset($d['stay_avg'], $d['up_avg']) && (float) $d['up_avg'] < (float) $d['stay_avg']) {
                    $v->errors()->add("config.designations.$i.up_avg", 'Move-up average must be at least the stay average.');
                }
            }
        }

        if ($key === 'closer') {
            $retention = array_values($c['retention'] ?? []);
            $shares = array_map(fn ($r) => (float) ($r['min_share_pct'] ?? -1), $retention);
            if ($retention && ! in_array(0.0, $shares, true)) {
                $v->errors()->add('config.retention', 'The retention table needs a 0% row.');
            }
            if (count($shares) !== count(array_unique($shares))) {
                $v->errors()->add('config.retention', 'Retention rows need different % values.');
            }
            $pre = count(array_filter($designations, fn ($d) => ! empty($d['is_pre'])));
            $top = count(array_filter($designations, fn ($d) => ! empty($d['is_top'])));
            if ($pre > 1) {
                $v->errors()->add('config.designations', 'Only one designation can be marked Pre.');
            }
            if ($top > 1) {
                $v->errors()->add('config.designations', 'Only one designation can be marked Top.');
            }
        }
    }

    /** Cast every value to its schema type and drop anything not in the schema. */
    private static function normalise(array $schema, array $defaults, array $config): array
    {
        $out = [];
        foreach ($schema as $section) {
            if (! empty($section['texts'])) {
                foreach (array_keys($defaults['texts']) as $t) {
                    $out['texts'][$t] = (string) ($config['texts'][$t] ?? '');
                }

                continue;
            }
            if (! empty($section['repeater'])) {
                $r = $section['repeater'];
                $rows = [];
                foreach (array_values($config[$r] ?? []) as $row) {
                    $clean = [];
                    foreach ($section['columns'] as $col) {
                        $clean[$col['key']] = self::cast($col, $row[$col['key']] ?? null);
                    }
                    $rows[] = $clean;
                }
                if ($r === 'retention') {
                    usort($rows, fn ($a, $b) => $b['min_share_pct'] <=> $a['min_share_pct']);
                }
                $out[$r] = $rows;

                continue;
            }
            foreach ($section['fields'] as $field) {
                if (! empty($section['example'])) {
                    $out['example'][$field['key']] = self::cast($field, $config['example'][$field['key']] ?? null, true);
                } else {
                    $out[$field['key']] = self::cast($field, $config[$field['key']] ?? null);
                }
            }
        }

        return $out;
    }

    private static function cast(array $field, mixed $value, bool $nullable = false): mixed
    {
        if ($field['type'] === 'checkbox') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        if ($value === null || $value === '') {
            return $nullable || $field['type'] !== 'number' ? ($nullable ? null : '') : 0;
        }
        if ($field['type'] === 'number') {
            $f = (float) $value;

            return floor($f) === $f && abs($f) < PHP_INT_MAX ? (int) $f : $f;
        }

        return trim((string) $value);
    }
}
