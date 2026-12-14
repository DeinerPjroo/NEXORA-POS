<?php

namespace App\Domains\Studio;

use Illuminate\Support\Facades\Validator;

final class PaymentsLayoutSchema
{
    public const BOUNDS = ['method_columns' => [1, 4], 'method_height' => [48, 88], 'font_size' => [14, 18], 'gap' => [6, 14], 'radius' => [4, 16], 'change_size' => [32, 60], 'keypad_font_size' => [20, 28]];

    public static function defaults(): array
    {
        return ['schema_version' => 1, 'tokens' => ['method_columns' => 3, 'method_height' => 64, 'font_size' => 14, 'gap' => 8, 'radius' => 10, 'change_size' => 40, 'keypad_font_size' => 22, 'received_color' => '#1769bd', 'change_color' => '#128568', 'confirm_color' => '#128568']];
    }

    public static function validate(array $config): array
    {
        $colors = ['received_color', 'change_color', 'confirm_color'];
        $keys = [...array_keys(self::BOUNDS), ...$colors];
        $rules = ['config' => ['required', 'array:schema_version,tokens'], 'config.schema_version' => ['required', 'integer', 'in:1'], 'config.tokens' => ['required', 'array:'.implode(',', $keys)]];
        foreach (self::BOUNDS as $key => [$min, $max]) {
            $rules['config.tokens.'.$key] = ['required', 'integer', 'between:'.$min.','.$max];
        }
        foreach ($colors as $key) {
            $rules['config.tokens.'.$key] = ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'];
        }
        Validator::make(['config' => $config], $rules)->validate();
        foreach (array_keys(self::BOUNDS) as $key) {
            $config['tokens'][$key] = (int) $config['tokens'][$key];
        }

        return $config;
    }
}
