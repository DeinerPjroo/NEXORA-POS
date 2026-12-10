<?php

namespace App\Domains\Studio;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class TablesLayoutSchema
{
    public const FIELDS = ['capacity', 'waiter', 'elapsed', 'kitchen', 'due', 'history'];

    public static function defaults(): array
    {
        return ['schema_version' => 1, 'tokens' => ['card_width' => 200, 'card_height' => 220, 'gap' => 9, 'radius' => 10, 'font_size' => 16, 'columns' => 0, 'available' => '#20a68a', 'occupied' => '#dc9940', 'paid' => '#7258df', 'billing' => '#d46b41', 'reserved' => '#397dd9', 'blocked' => '#657184'], 'options' => ['capacity' => true, 'symbol' => false, 'waiter' => false, 'elapsed' => true, 'kitchen' => false, 'due' => false, 'history' => false], 'field_order' => self::FIELDS];
    }

    public static function validate(array $config): array
    {
        $rules = ['config' => ['required', 'array:schema_version,tokens,options,field_order'], 'config.schema_version' => ['required', 'integer', 'in:1'], 'config.tokens' => ['required', 'array:card_width,card_height,gap,radius,font_size,columns,available,occupied,paid,billing,reserved,blocked'], 'config.options' => ['required', 'array:capacity,symbol,waiter,elapsed,kitchen,due,history'], 'config.field_order' => ['sometimes', 'array', 'list', 'size:6'], 'config.field_order.*' => ['required', Rule::in(self::FIELDS), 'distinct:strict']];
        foreach (['card_width' => '130,300', 'card_height' => '130,360', 'gap' => '6,24', 'radius' => '4,16', 'font_size' => '14,20', 'columns' => '0,10'] as $key => $bounds) {
            $rules['config.tokens.'.$key] = [$key === 'columns' ? 'sometimes' : 'required', 'integer', 'between:'.$bounds];
        }
        foreach (['available', 'occupied', 'paid', 'billing', 'reserved', 'blocked'] as $key) {
            $rules['config.tokens.'.$key] = [in_array($key, ['available', 'occupied', 'paid']) ? 'required' : 'sometimes', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'];
        }
        foreach (['capacity', 'symbol', 'waiter', 'elapsed', 'kitchen', 'due', 'history'] as $key) {
            $rules['config.options.'.$key] = [in_array($key, ['capacity', 'symbol']) ? 'required' : 'sometimes', 'boolean'];
        }
        Validator::make(['config' => $config], $rules)->validate();
        $config['tokens'] = [...self::defaults()['tokens'], ...$config['tokens']];
        $config['options'] = [...array_fill_keys(['waiter', 'elapsed', 'kitchen', 'due', 'history'], false), ...$config['options']];
        $config['field_order'] ??= self::FIELDS;
        foreach (['card_width', 'card_height', 'gap', 'radius', 'font_size', 'columns'] as $key) {
            $config['tokens'][$key] = (int) $config['tokens'][$key];
        }
        foreach ($config['options'] as $key => $value) {
            $config['options'][$key] = (bool) $value;
        }
        $config['schema_version'] = 1;

        return $config;
    }
}
