<?php

namespace Tests\Feature;

use App\Domains\Studio\TablesLayoutSchema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TablesSchemaCompatibilityTest extends TestCase
{
    public function test_tables_accept_existing_schema_and_validate_optional_order_colors_and_columns(): void
    {
        $legacy = ['schema_version' => 1, 'tokens' => ['card_width' => 160, 'card_height' => 156, 'gap' => 9, 'radius' => 10, 'font_size' => 14, 'available' => '#20a68a', 'occupied' => '#dc9940', 'paid' => '#7258df'], 'options' => ['capacity' => true, 'symbol' => true]];
        $config = TablesLayoutSchema::validate($legacy);
        $this->assertSame(0, $config['tokens']['columns']);
        $this->assertFalse($config['options']['history']);
        $config['field_order'] = array_reverse(TablesLayoutSchema::FIELDS);
        $config['tokens']['columns'] = 4;
        $this->assertSame(4, TablesLayoutSchema::validate($config)['tokens']['columns']);
        foreach (['field_order', 'color', 'columns', 'unknown'] as $bad) {
            $value = $config;
            if ($bad === 'field_order') {
                $value['field_order'] = array_fill(0, 6, 'history');
            }
            if ($bad === 'color') {
                $value['tokens']['reserved'] = 'url(javascript:1)';
            }
            if ($bad === 'columns') {
                $value['tokens']['columns'] = 99;
            }
            if ($bad === 'unknown') {
                $value['options']['total'] = false;
            }
            try {
                TablesLayoutSchema::validate($value);
                $this->fail('Unsafe table configuration accepted');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
