<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Validation\Rule;

final class ProductAttributes
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(?Category $category): array
    {
        $base = self::baseRules($category);
        $extras = self::extras($category?->slug ?? '');
        foreach ($extras as $key => $rule) {
            $base['attributes.'.$key] ??= $rule;
        }

        return $base;
    }

    /**
     * Optional, richer fields per sub-category. Never required so older app builds keep posting.
     *
     * @return array<string, mixed>
     */
    private static function extras(string $slug): array
    {
        $age = ['nullable', Rule::in(['lt1', '1_2', '2_4', '4_plus'])];
        $bill = ['nullable', 'boolean'];
        $owners = ['nullable', Rule::in(['1', '2', '3', '4_plus'])];
        $insurance = ['nullable', Rule::in(['comprehensive', 'third_party', 'expired'])];
        $facing = ['nullable', Rule::in(['east', 'west', 'north', 'south', 'north_east', 'north_west', 'south_east', 'south_west'])];
        $listedBy = ['nullable', Rule::in(['owner', 'dealer', 'builder'])];
        $sqft = ['nullable', 'integer', 'min:1', 'max:1000000'];
        $money = ['nullable', 'integer', 'min:0', 'max:99999999'];
        $text = ['nullable', 'string', 'max:70'];
        $parking = ['nullable', Rule::in(['0', '1', '2', '3_plus'])];
        $furnitureCommon = ['age' => $age, 'delivery' => ['nullable', 'boolean']];
        $electronicsCommon = ['age' => $age, 'bill' => $bill];
        $fashionCommon = [
            'item' => ['nullable', Rule::in(['clothing', 'footwear', 'watch', 'bag', 'jewellery', 'accessories'])],
            'brand_name' => ['nullable', 'string', 'max:40'],
        ];
        $home = [
            'bathrooms' => ['nullable', Rule::in(['1', '2', '3', '4'])],
            'construction' => ['nullable', Rule::in(['ready', 'under_construction'])],
            'listed_by' => $listedBy,
            'super_area' => $sqft,
            'carpet_area' => $sqft,
            'maintenance' => $money,
            'total_floors' => ['nullable', 'integer', 'min:0', 'max:200'],
            'floor_no' => ['nullable', 'integer', 'min:0', 'max:200'],
            'parking' => $parking,
            'facing' => $facing,
            'project_name' => $text,
            'deposit' => $money,
            'bachelors' => ['nullable', 'boolean'],
        ];
        $petCommon = [
            'breed' => ['nullable', 'string', 'max:40'],
            'pet_age' => ['nullable', Rule::in(['lt3m', '3_6m', '6_12m', '1y_plus'])],
            'pet_gender' => ['nullable', Rule::in(['male', 'female'])],
            'vaccinated' => ['nullable', 'boolean'],
        ];

        return match (true) {
            $slug === 'mobile-phones' => [
                'storage' => ['nullable', Rule::in(['32', '64', '128', '256', '512', '1tb'])],
                'ram' => ['nullable', Rule::in(['2', '3', '4', '6', '8', '12', '16'])],
                'color' => ['nullable', 'string', 'max:30'],
                'age' => $age,
                'box' => ['nullable', 'boolean'],
                'battery_health' => ['nullable', 'integer', 'min:1', 'max:100'],
            ],
            $slug === 'mobile-tablets' => [
                'tablet_type' => ['nullable', Rule::in(['ipad', 'android', 'windows', 'other'])],
                'storage' => ['nullable', Rule::in(['32', '64', '128', '256', '512', '1tb'])],
                'connectivity' => ['nullable', Rule::in(['wifi', 'cellular'])],
                'age' => $age,
            ],
            $slug === 'mobile-accessories' => [
                'accessory_for' => ['nullable', Rule::in(['mobile', 'tablets'])],
                'accessory' => ['nullable', Rule::in(['charger', 'cover', 'earphones', 'power_bank', 'screen_guard', 'smartwatch', 'other'])],
            ],
            $slug === 'vehicle-cars' => [
                'owners' => $owners,
                'body_type' => ['nullable', Rule::in(['hatchback', 'sedan', 'suv', 'muv', 'luxury', 'other'])],
                'insurance' => $insurance,
                'color' => ['nullable', 'string', 'max:30'],
                'registration' => ['nullable', 'string', 'max:20'],
            ],
            $slug === 'vehicle-bikes' => [
                'bike_type' => ['nullable', Rule::in(['motorcycle', 'scooter', 'sports', 'electric_bike'])],
                'owners' => $owners,
                'insurance' => $insurance,
                'engine_cc' => ['nullable', 'integer', 'min:50', 'max:2000'],
            ],
            $slug === 'vehicle-commercial' => [
                'commercial_type' => ['nullable', Rule::in(['truck', 'pickup', 'tempo', 'bus', 'tractor', 'auto', 'other'])],
                'owners' => $owners,
                'permit' => ['nullable', Rule::in(['national', 'state', 'none'])],
            ],
            $slug === 'vehicle-spare' => [
                'part_for' => ['nullable', Rule::in(['car', 'bike', 'commercial'])],
                'part_type' => ['nullable', Rule::in(['tyre', 'battery', 'engine', 'body', 'lights', 'audio', 'other'])],
            ],
            $slug === 'electronics-laptops' => $electronicsCommon + [
                'processor' => ['nullable', Rule::in(['i3', 'i5', 'i7', 'i9', 'ryzen', 'apple_m', 'other'])],
                'ram' => ['nullable', Rule::in(['4', '8', '16', '32'])],
                'ssd' => ['nullable', Rule::in(['128', '256', '512', '1tb', '2tb'])],
            ],
            $slug === 'electronics-tv' => $electronicsCommon + [
                'screen_size' => ['nullable', Rule::in(['32', '40_43', '50_55', '65_plus'])],
                'tv_type' => ['nullable', Rule::in(['led', 'smart', 'oled', 'qled'])],
            ],
            $slug === 'electronics-appliances' => $electronicsCommon + [
                'appliance' => ['nullable', Rule::in(['fridge', 'washing_machine', 'ac', 'microwave', 'water_purifier', 'cooler', 'other'])],
                'energy_rating' => ['nullable', Rule::in(['1', '2', '3', '4', '5'])],
            ],
            $slug === 'electronics-cameras' => $electronicsCommon + [
                'camera_type' => ['nullable', Rule::in(['dslr', 'mirrorless', 'action', 'lens', 'other'])],
            ],
            $slug === 'electronics' => $electronicsCommon,
            $slug === 'furniture-sofa' => $furnitureCommon + ['seats' => ['nullable', Rule::in(['2', '3', '5', '7_plus'])]],
            $slug === 'furniture-bed' => $furnitureCommon + [
                'bed_size' => ['nullable', Rule::in(['single', 'double', 'queen', 'king'])],
                'storage_bed' => ['nullable', 'boolean'],
            ],
            $slug === 'furniture-tables' => $furnitureCommon + ['table_type' => ['nullable', Rule::in(['dining', 'study', 'coffee', 'office'])]],
            $slug === 'furniture-wardrobe' => $furnitureCommon + ['doors_count' => ['nullable', Rule::in(['2', '3', '4_plus'])]],
            str_starts_with($slug, 'furniture') => $furnitureCommon,
            str_starts_with($slug, 'fashion') => $fashionCommon,
            in_array($slug, ['properties', 'property-apartments', 'property-houses'], true) => $home,
            $slug === 'property-plots' => [
                'plot_area' => $sqft,
                'length' => ['nullable', 'integer', 'min:1', 'max:10000'],
                'breadth' => ['nullable', 'integer', 'min:1', 'max:10000'],
                'facing' => $facing,
                'listed_by' => $listedBy,
                'corner' => ['nullable', 'boolean'],
                'boundary' => ['nullable', 'boolean'],
                'project_name' => $text,
            ],
            $slug === 'property-shops-offices' => [
                'super_area' => $sqft,
                'carpet_area' => $sqft,
                'washrooms' => $parking,
                'parking' => $parking,
                'listed_by' => $listedBy,
                'maintenance' => $money,
                'deposit' => $money,
                'project_name' => $text,
            ],
            $slug === 'property-pg' => [
                'pg_type' => ['nullable', Rule::in(['boys', 'girls', 'co_living'])],
                'sharing' => ['nullable', Rule::in(['single', 'double', 'triple', 'dorm'])],
                'meals' => ['nullable', 'boolean'],
                'listed_by' => $listedBy,
                'parking' => $parking,
                'deposit' => $money,
            ],
            in_array($slug, ['pets-dogs', 'pets-cats'], true) => $petCommon,
            str_starts_with($slug, 'pets') => [
                'breed' => ['nullable', 'string', 'max:40'],
                'pet_item' => ['nullable', Rule::in(['food', 'cage', 'aquarium', 'toys', 'grooming', 'other'])],
            ],
            $slug === 'hobbies-books' => [
                'book_type' => ['nullable', Rule::in(['school', 'college', 'competitive', 'novels', 'other'])],
                'language' => ['nullable', Rule::in(['english', 'hindi', 'other'])],
            ],
            $slug === 'hobbies-music' => ['instrument' => ['nullable', Rule::in(['guitar', 'keyboard', 'drums', 'violin', 'other'])]],
            $slug === 'hobbies-gym' => ['equipment' => ['nullable', Rule::in(['treadmill', 'cycle', 'dumbbells', 'bench', 'other'])]],
            $slug === 'hobbies-sports' => ['sport' => ['nullable', 'string', 'max:40']],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseRules(?Category $category): array
    {
        return match (self::fieldSlug($category)) {
            'mobiles' => self::wrap([
                'brand' => ['required', Rule::in(['apple', 'samsung', 'xiaomi', 'vivo', 'other'])],
                'storage' => ['required', Rule::in(['64', '128', '256', '512'])],
                'bill' => ['required', 'boolean'],
            ]),
            'mobile-phones' => self::wrap([
                'brand' => ['required', 'string', 'min:2', 'max:40'],
                'model' => ['required', 'string', 'min:2', 'max:60'],
                'variant' => ['nullable', 'string', 'max:40'],
                'bill' => ['required', 'boolean'],
            ]),
            'vehicle-cars' => self::wrap([
                'brand' => ['required', 'string', 'min:2', 'max:40'],
                'model' => ['required', 'string', 'min:2', 'max:60'],
                'variant' => ['nullable', 'string', 'max:40'],
                'year' => ['required', 'integer', 'min:1990', 'max:2027'],
                'km' => ['required', 'integer', 'min:0', 'max:500000'],
                'fuel' => ['required', Rule::in(['petrol', 'diesel', 'cng', 'electric'])],
                'transmission' => ['required', Rule::in(['manual', 'automatic'])],
            ]),
            'vehicle-bikes' => self::wrap([
                'brand' => ['required', 'string', 'min:2', 'max:40'],
                'model' => ['required', 'string', 'min:2', 'max:60'],
                'variant' => ['nullable', 'string', 'max:40'],
                'year' => ['required', 'integer', 'min:1990', 'max:2027'],
                'km' => ['required', 'integer', 'min:0', 'max:500000'],
            ]),
            'electronics' => self::wrap([
                'brand' => ['required', 'string', 'min:2', 'max:40'],
                'warranty' => ['required', 'boolean'],
                'working' => ['required', 'boolean'],
            ]),
            'vehicles' => self::wrap([
                'year' => ['required', 'integer', 'min:1990', 'max:2027'],
                'km' => ['required', 'integer', 'min:0', 'max:500000'],
                'fuel' => ['required', Rule::in(['petrol', 'diesel', 'cng', 'electric'])],
            ]),
            'furniture' => self::wrap([
                'material' => ['required', Rule::in(['wood', 'metal', 'fabric', 'plastic'])],
                'assembly' => ['required', 'boolean'],
            ]),
            'fashion' => self::wrap([
                'size' => ['required', Rule::in(['xs', 's', 'm', 'l', 'xl', 'free'])],
                'gender' => ['required', Rule::in(['men', 'women', 'unisex'])],
            ]),
            'properties' => self::wrap([
                'purpose' => ['required', Rule::in(['rent', 'sale'])],
                'bhk' => ['required', Rule::in(['1', '2', '3', '4'])],
                'furnishing' => ['required', Rule::in(['unfurnished', 'semi', 'full'])],
                'bathrooms' => ['nullable', Rule::in(['1', '2', '3', '4'])],
                'area_sqft' => ['nullable', 'integer', 'min:50', 'max:20000'],
            ]),
            'property-plots' => self::wrap([
                'purpose' => ['required', Rule::in(['rent', 'sale'])],
            ]),
            'property-shops-offices' => self::wrap([
                'purpose' => ['required', Rule::in(['rent', 'sale'])],
                'furnishing' => ['required', Rule::in(['unfurnished', 'semi', 'full'])],
            ]),
            'property-pg' => self::wrap([
                'furnishing' => ['required', Rule::in(['unfurnished', 'semi', 'full'])],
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
            'mobiles' => ['brand' => 'apple', 'storage' => '128', 'bill' => true],
            'electronics' => ['brand' => 'Dell', 'warranty' => false, 'working' => true],
            'vehicles' => ['year' => 2019, 'km' => 32000, 'fuel' => 'petrol'],
            'furniture' => ['material' => 'wood', 'assembly' => true],
            'fashion' => ['size' => 'm', 'gender' => 'unisex'],
            'properties' => ['purpose' => 'rent', 'bhk' => '2', 'furnishing' => 'semi'],
            'mobile-phones' => ['brand' => 'Apple', 'model' => 'iPhone 13', 'variant' => '128 GB', 'bill' => true],
            'vehicle-cars' => ['brand' => 'Maruti Suzuki', 'model' => 'Swift', 'variant' => 'VXi', 'year' => 2020, 'km' => 28000, 'fuel' => 'petrol', 'transmission' => 'manual'],
            'vehicle-bikes' => ['brand' => 'Honda', 'model' => 'Activa', 'variant' => 'Disc', 'year' => 2022, 'km' => 12000, 'bike_type' => 'scooter', 'owners' => '1'],
            'vehicle-commercial' => ['year' => 2018, 'km' => 90000, 'fuel' => 'diesel', 'commercial_type' => 'pickup', 'permit' => 'state'],
            'property-apartments' => ['purpose' => 'sale', 'bhk' => '3', 'furnishing' => 'semi', 'bathrooms' => '2', 'super_area' => 1450, 'parking' => '1', 'facing' => 'east', 'listed_by' => 'owner'],
            'property-plots' => ['purpose' => 'sale', 'plot_area' => 1800, 'length' => 60, 'breadth' => 30, 'corner' => true],
            'property-shops-offices' => ['purpose' => 'rent', 'furnishing' => 'full', 'super_area' => 600, 'washrooms' => '1', 'deposit' => 50000],
            'property-pg' => ['furnishing' => 'full', 'pg_type' => 'girls', 'sharing' => 'double', 'meals' => true],
            'electronics-laptops' => ['brand' => 'Lenovo', 'warranty' => false, 'working' => true, 'processor' => 'i5', 'ram' => '16', 'ssd' => '512'],
        ];
    }

    private static function fieldSlug(?Category $category): ?string
    {
        $slug = $category?->slug;
        if ($slug === null) {
            return null;
        }
        if (in_array($slug, ['property-plots', 'property-shops-offices', 'property-pg'], true)) {
            return $slug;
        }
        if (str_starts_with($slug, 'property-')) {
            return 'properties';
        }
        if ($slug === 'vehicle-commercial') {
            return 'vehicles';
        }
        if (str_starts_with($slug, 'electronics-')) {
            return 'electronics';
        }
        if (str_starts_with($slug, 'furniture-')) {
            return 'furniture';
        }
        if (str_starts_with($slug, 'fashion-')) {
            return 'fashion';
        }

        return $slug;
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
