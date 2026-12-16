<?php

namespace App\Domains\Cloud;

use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudWebsite;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class CommercialWebsite
{
    public function defaults(): array
    {
        return json_decode(file_get_contents(resource_path('website/default.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function published(): array
    {
        $data = Schema::hasTable('cloud_websites') ? CloudWebsite::find(1)?->published : null;

        return $data ?? $this->defaults();
    }

    public function policy(array $data): ?string
    {
        return $data['legal']['privacy'] !== '' && $data['legal']['data_policy'] !== ''
            ? hash('sha256', json_encode([$data['legal']['privacy'], $data['legal']['data_policy']], JSON_THROW_ON_ERROR)) : null;
    }

    public function validate(array $input): array
    {
        $sections = ['benefits', 'showcase', 'features', 'solutions', 'studio', 'plans', 'faq', 'contact'];
        $modules = array_column($this->defaults()['features'], 'id');
        $text = function ($attribute, $value, $fail) {
            if (is_string($value) && preg_match('/[<>\x00-\x08]/u', $value)) {
                $fail('Utiliza texto sin HTML ni codigo.');
            }
        };
        $image = function ($attribute, $value, $fail) {
            if ($value === '') {
                return;
            }
            if (! preg_match('~\A(?:/nexora\.svg|/commercial/[a-zA-Z0-9_/-]+\.(?:png|jpg|webp|svg)|https://[a-zA-Z0-9.-]+(?::443)?/[^\s<>]+\.(?:png|jpg|jpeg|webp|svg))\z~', $value)) {
                $fail('Utiliza una imagen publica HTTPS o un recurso comercial autorizado.');
            }
        };
        $rules = [
            'brand' => ['required', 'array:slogan,primary,navy,logo,favicon,share_image'],
            'brand.slogan' => ['required', 'string', 'max:100'], 'brand.primary' => ['required', 'in:#1769cb'],
            'brand.navy' => ['required', Rule::in(['#0b1d36', '#102b4f', '#0b2447'])],
            'brand.logo' => ['required', 'string', 'max:500', $image], 'brand.favicon' => ['required', 'string', 'max:500', $image], 'brand.share_image' => ['present', 'string', 'max:500', $image],
            'hero' => ['required', 'array:eyebrow,title,description,primary_cta,secondary_cta'],
            'sections' => ['present', 'array', 'list', 'max:8'], 'sections.*' => ['required', 'distinct', Rule::in($sections)],
            'benefits' => ['required', 'array', 'list', 'min:1', 'max:12'], 'benefits.*' => ['array:title,text'],
            'features' => ['present', 'array', 'list', 'max:14'], 'features.*' => ['array:id,title,text,bullets'], 'features.*.id' => ['required', 'distinct', Rule::in($modules)],
            'features.*.bullets' => ['required', 'array', 'list', 'max:8'], 'features.*.bullets.*' => ['required', 'string', 'max:220'],
            'solutions' => ['present', 'array', 'list', 'max:11'], 'solutions.*' => ['array:id,title,text,modules'], 'solutions.*.id' => ['required', 'distinct', Rule::in(array_column($this->defaults()['solutions'], 'id'))],
            'solutions.*.modules' => ['required', 'array', 'list', 'max:14'], 'solutions.*.modules.*' => ['required', Rule::in($modules)],
            'faq' => ['present', 'array', 'list', 'max:30'], 'faq.*' => ['array:title,text'],
            'contact' => ['required', 'array:email,phone,whatsapp,hours,socials'], 'contact.email' => ['present', 'nullable', 'email', 'max:150'],
            'contact.phone' => ['present', 'nullable', 'regex:/\A\+?[0-9 ()-]{7,24}\z/'], 'contact.whatsapp' => ['present', 'nullable', 'regex:/\A[1-9][0-9]{9,14}\z/'], 'contact.hours' => ['present', 'nullable', 'string', 'max:250'],
            'contact.socials' => ['present', 'array', 'list', 'max:6'], 'contact.socials.*' => ['array:label,url'], 'contact.socials.*.label' => ['required', 'string', 'max:40'], 'contact.socials.*.url' => ['required', 'url:https', 'max:500'],
            'seo' => ['required', 'array:title,description,site_url,indexable'], 'seo.title' => ['required', 'string', 'max:100'], 'seo.description' => ['required', 'string', 'max:300'], 'seo.site_url' => ['present', 'nullable', 'url:https', 'max:250'], 'seo.indexable' => ['required', 'boolean'],
            'legal' => ['required', 'array:privacy,terms,data_policy'],
            'plan_ids' => ['present', 'array', 'list', 'max:12'], 'plan_ids.*' => ['required', 'uuid', 'distinct'], 'featured_plan' => ['present', 'nullable', 'uuid'], 'plan_note' => ['required', 'string', 'max:1000'],
        ];
        foreach (['eyebrow', 'title', 'description', 'primary_cta', 'secondary_cta'] as $key) {
            $rules['hero.'.$key] = ['required', 'string', 'max:500'];
        }
        foreach (['benefits', 'features', 'solutions', 'faq'] as $key) {
            $rules[$key.'.*.title'] = ['required', 'string', 'max:140'];
            $rules[$key.'.*.text'] = ['required', 'string', 'max:2000'];
        }
        foreach (['privacy', 'terms', 'data_policy'] as $key) {
            $rules['legal.'.$key] = ['present', 'string', 'max:20000'];
        }
        Validator::make($input, $rules)->after(function ($validator) use ($input, $text) {
            if ($validator->errors()->any()) {
                return;
            }
            foreach ($input['solutions'] as $row) {
                if (count($row['modules']) !== count(array_unique($row['modules']))) {
                    $validator->errors()->add('solutions', 'No repitas modulos dentro de una solucion.');
                }
            }
            if (array_diff(array_keys($input), array_keys($this->defaults()))) {
                $validator->errors()->add('config', 'Configuracion desconocida.');
            }
            array_walk_recursive($input, function ($value, $key) use ($validator, $text) {
                $text($key, $value, fn ($error) => $validator->errors()->add('config', $error));
            });
            if (($input['featured_plan'] ?? null) && ! in_array($input['featured_plan'], $input['plan_ids'] ?? [], true)) {
                $validator->errors()->add('featured_plan', 'El destacado debe estar seleccionado.');
            }
            if (($input['seo']['indexable'] ?? false) && empty($input['seo']['site_url'])) {
                $validator->errors()->add('seo.site_url', 'Define la URL oficial antes de permitir indexacion.');
            }
            if (! empty($input['seo']['site_url'])) {
                $url = parse_url($input['seo']['site_url']);
                if (isset($url['query']) || isset($url['fragment']) || isset($url['user']) || isset($url['pass']) || ! empty($url['path']) && $url['path'] !== '/') {
                    $validator->errors()->add('seo.site_url', 'Utiliza solo el origen publico HTTPS.');
                }
            }
        })->validate();

        return $input;
    }

    public function plans(array $config): array
    {
        $result = [];
        foreach (CloudPlan::whereIn('public_id', $config['plan_ids'])->get() as $root) {
            $v = CloudPlanVersion::where('cloud_plan_id', $root->id)->where('revision', $root->revision)->first();
            $c = $v?->conditions;
            if (! $c || $c['state'] !== 'active' || ($c['visible'] ?? false) !== true || preg_match('/\b(demo|interno|internal)\b/iu', $c['name'])) {
                continue;
            }
            $row = ['id' => $root->public_id];
            foreach (['name', 'description', 'currency', 'monthly_price', 'annual_price', 'branch_limit', 'branch_unlimited', 'employee_limit', 'employee_unlimited', 'terminal_limit', 'terminal_unlimited', 'features', 'support_level', 'modules', 'payment_capabilities', 'display_order'] as $key) {
                $row[$key] = $c[$key] ?? null;
            }
            $row['module_labels'] = array_map(fn ($id) => CloudModules::AVAILABLE[$id] ?? $id, $c['modules']);
            $capabilities = $c['payment_capabilities'] ?? CloudPaymentCapabilities::LEGACY;
            $row['capability_labels'] = array_map(fn ($id) => CloudPaymentCapabilities::AVAILABLE[$id] ?? $id, $capabilities);
            $row['additional_limits'] = [];
            foreach (CloudPaymentCapabilities::LIMITS as $key => $label) {
                $capability = ['payment_capture_device' => 'capture_devices', 'payment_storage_mb' => 'evidence', 'payment_receiver' => 'receivers', 'payment_terminal' => 'card_terminals'][$key];
                $row['additional_limits'][] = ['key' => $key, 'label' => $label, 'included' => in_array($capability, $capabilities, true), 'limit' => $c[$key.'_limit'] ?? null, 'unlimited' => (bool) ($c[$key.'_unlimited'] ?? false)];
            }
            $row['recommended'] = $root->public_id === $config['featured_plan'];
            $result[] = $row;
        }
        usort($result, fn ($a, $b) => ($a['display_order'] <=> $b['display_order']) ?: strcmp($a['id'], $b['id']));

        return $result;
    }
}
