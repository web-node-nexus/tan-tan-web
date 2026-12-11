<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Validation\Rule;

final class ServiceAttributes
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(?Category $category): array
    {
        $rules = self::baseRules($category?->slug);
        if (! str_starts_with((string) $category?->slug, 'service-')) {
            return $rules;
        }
        $common = [
            'business_name' => ['nullable', 'string', 'max:60'],
            'availability' => ['nullable', Rule::in(['all_days', 'weekdays', 'weekends'])],
            'visit_charge' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'service_warranty' => ['nullable', 'boolean'],
        ];
        foreach ($common as $key => $rule) {
            $rules['attributes.'.$key] ??= $rule;
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseRules(?string $slug): array
    {
        return match ($slug) {
            'service-electrician' => self::wrap([
                'work_types' => ['required', 'array', 'min:1'],
                'work_types.*' => ['string', Rule::in(['wiring', 'fan', 'inverter', 'switchboard', 'appliance'])],
                'same_day' => ['required', 'boolean'],
                'experience_years' => ['required', 'integer', 'min:0', 'max:40'],
            ]),
            'service-plumber' => self::wrap([
                'work_types' => ['required', 'array', 'min:1'],
                'work_types.*' => ['string', Rule::in(['leak', 'tap', 'drain', 'bathroom', 'tank'])],
                'same_day' => ['required', 'boolean'],
                'brings_material' => ['required', 'boolean'],
            ]),
            'service-carpenter' => self::wrap([
                'work_types' => ['required', 'array', 'min:1'],
                'work_types.*' => ['string', Rule::in(['repair', 'new_furniture', 'doors', 'modular'])],
                'home_visit' => ['required', 'boolean'],
            ]),
            'service-packers-movers' => self::wrap([
                'move_type' => ['required', Rule::in(['local', 'intercity'])],
                'vehicle' => ['required', Rule::in(['tempo', 'pickup', 'truck'])],
                'helpers' => ['required', 'integer', 'min:1', 'max:8'],
                'packing_included' => ['required', 'boolean'],
            ]),
            'service-driver' => self::wrap([
                'duty' => ['required', Rule::in(['local', 'outstation'])],
                'shift' => ['required', Rule::in(['part_time', 'full_time'])],
                'own_vehicle' => ['required', 'boolean'],
            ]),
            'service-maid' => self::wrap([
                'duties' => ['required', 'array', 'min:1'],
                'duties.*' => ['string', Rule::in(['cleaning', 'cooking', 'babysitting', 'elderly'])],
                'stay' => ['required', Rule::in(['live_out', 'live_in'])],
                'timing' => ['required', Rule::in(['morning', 'full_day'])],
            ]),
            'service-daily-needs' => self::wrap([
                'need' => ['required', Rule::in(['laundry', 'grocery', 'tuition', 'pest_control', 'other'])],
                'available_today' => ['required', 'boolean'],
            ]),
            'service-education' => self::wrap([
                'subject' => ['required', Rule::in(['school_tuition', 'college', 'competitive', 'language', 'music_dance', 'computer', 'other'])],
                'class_mode' => ['required', Rule::in(['home', 'center', 'online'])],
                'class_size' => ['nullable', Rule::in(['one_on_one', 'group'])],
                'demo_class' => ['nullable', 'boolean'],
            ]),
            'service-beauty' => self::wrap([
                'beauty_type' => ['required', Rule::in(['salon_home', 'makeup', 'mehendi', 'spa_massage', 'fitness', 'yoga'])],
                'serves' => ['nullable', Rule::in(['women', 'men', 'all'])],
            ]),
            'service-repair' => self::wrap([
                'devices' => ['required', 'array', 'min:1'],
                'devices.*' => ['string', Rule::in(['mobile', 'laptop', 'tv', 'ac', 'fridge', 'washing_machine', 'ro', 'other'])],
                'home_visit' => ['nullable', 'boolean'],
                'same_day' => ['nullable', 'boolean'],
            ]),
            'service-cleaning' => self::wrap([
                'cleaning_type' => ['required', 'array', 'min:1'],
                'cleaning_type.*' => ['string', Rule::in(['home_deep', 'sofa', 'bathroom', 'kitchen', 'water_tank', 'pest_control', 'car'])],
                'supplies_included' => ['nullable', 'boolean'],
            ]),
            'service-renovation' => self::wrap([
                'renovation_type' => ['required', 'array', 'min:1'],
                'renovation_type.*' => ['string', Rule::in(['painting', 'tiles', 'plumbing', 'false_ceiling', 'interior', 'waterproofing', 'civil'])],
                'free_estimate' => ['nullable', 'boolean'],
            ]),
            'service-tours' => self::wrap([
                'tour_type' => ['required', Rule::in(['taxi', 'tour_package', 'bus', 'hotel', 'ticketing'])],
                'vehicle_ac' => ['nullable', 'boolean'],
                'outstation' => ['nullable', 'boolean'],
            ]),
            'service-legal' => self::wrap([
                'legal_type' => ['required', 'array', 'min:1'],
                'legal_type.*' => ['string', Rule::in(['rent_agreement', 'property_docs', 'gst', 'affidavit', 'passport', 'court_cases', 'other'])],
                'online_service' => ['nullable', 'boolean'],
            ]),
            default => [
                'attributes' => ['nullable', 'array'],
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function onlyKnown(?Category $category, array $attributes): array
    {
        $allowed = [];
        foreach (array_keys(self::rules($category)) as $key) {
            if (! str_starts_with($key, 'attributes.')) {
                continue;
            }
            $name = explode('.', substr($key, strlen('attributes.')))[0];
            $allowed[$name] = true;
        }

        return array_intersect_key($attributes, $allowed);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function examples(): array
    {
        return [
            'service-electrician' => ['work_types' => ['wiring', 'fan'], 'same_day' => true, 'experience_years' => 6],
            'service-plumber' => ['work_types' => ['leak', 'drain'], 'same_day' => true, 'brings_material' => false],
            'service-carpenter' => ['work_types' => ['repair', 'doors'], 'home_visit' => true],
            'service-packers-movers' => ['move_type' => 'local', 'vehicle' => 'tempo', 'helpers' => 3, 'packing_included' => true],
            'service-driver' => ['duty' => 'local', 'shift' => 'full_time', 'own_vehicle' => true],
            'service-maid' => ['duties' => ['cleaning', 'cooking'], 'stay' => 'live_out', 'timing' => 'morning'],
            'service-daily-needs' => ['need' => 'laundry', 'available_today' => true],
            'service-education' => ['subject' => 'school_tuition', 'class_mode' => 'home', 'demo_class' => true, 'availability' => 'weekdays'],
            'service-beauty' => ['beauty_type' => 'makeup', 'serves' => 'women'],
            'service-repair' => ['devices' => ['ac', 'fridge'], 'home_visit' => true, 'visit_charge' => 199],
            'service-cleaning' => ['cleaning_type' => ['home_deep', 'sofa'], 'supplies_included' => true],
            'service-renovation' => ['renovation_type' => ['painting'], 'free_estimate' => true, 'business_name' => 'Rang Mahal Painters'],
            'service-tours' => ['tour_type' => 'taxi', 'vehicle_ac' => true, 'outstation' => true],
            'service-legal' => ['legal_type' => ['rent_agreement'], 'online_service' => true],
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function wrap(array $fields): array
    {
        $rules = ['attributes' => ['required', 'array']];
        foreach ($fields as $key => $rule) {
            $rules['attributes.'.$key] = $rule;
        }

        return $rules;
    }
}
