<?php

namespace Database\Seeders;

use App\Models\CatalogNode;
use App\Models\Category;
use App\Support\CatalogTree;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $children = [
            'mobiles' => [
                ['mobile-phones', 'Mobile phones', 'मोबाइल फ़ोन'],
                ['mobile-tablets', 'Tablets', 'टैबलेट'],
                ['mobile-accessories', 'Accessories', 'एक्सेसरीज़'],
            ],
            'vehicles' => [
                ['vehicle-cars', 'Cars', 'कार'],
                ['vehicle-bikes', 'Bikes', 'बाइक'],
                ['vehicle-spare', 'Spare parts', 'स्पेयर पार्ट्स'],
            ],
            'properties' => [
                ['property-apartments', 'Apartments', 'अपार्टमेंट'],
                ['property-houses', 'Houses', 'मकान'],
                ['property-plots', 'Plots', 'प्लॉट'],
            ],
            'electronics' => [
                ['electronics-laptops', 'Laptops', 'लैपटॉप'],
                ['electronics-tv', 'TVs', 'टीवी'],
                ['electronics-appliances', 'Appliances', 'उपकरण'],
            ],
            'furniture' => [
                ['furniture-sofa', 'Sofa', 'सोफा'],
                ['furniture-bed', 'Bed', 'बेड'],
                ['furniture-tables', 'Tables', 'मेज़'],
            ],
            'fashion' => [
                ['fashion-men', 'Men', 'पुरुष'],
                ['fashion-women', 'Women', 'महिला'],
                ['fashion-kids', 'Kids', 'बच्चे'],
            ],
            'pets' => [
                ['pets-dogs', 'Dogs', 'कुत्ते'],
                ['pets-cats', 'Cats', 'बिल्लियाँ'],
                ['pets-fish', 'Fish & Aquarium', 'मछली और एक्वेरियम'],
                ['pets-birds', 'Birds', 'पक्षी'],
                ['pets-accessories', 'Pet food & accessories', 'पालतू खाना और एक्सेसरीज़'],
            ],
            'hobbies' => [
                ['hobbies-books', 'Books', 'किताबें'],
                ['hobbies-sports', 'Sports equipment', 'खेल का सामान'],
                ['hobbies-music', 'Musical instruments', 'संगीत वाद्ययंत्र'],
                ['hobbies-gym', 'Gym & fitness', 'जिम और फिटनेस'],
            ],
        ];
        $more = [
            'vehicles' => [['vehicle-commercial', 'Commercial vehicles', 'कमर्शियल वाहन']],
            'properties' => [
                ['property-shops-offices', 'Shops & Offices', 'दुकान और ऑफिस'],
                ['property-pg', 'PG & Guest Houses', 'पीजी और गेस्ट हाउस'],
            ],
            'electronics' => [['electronics-cameras', 'Cameras & lenses', 'कैमरा और लेंस']],
            'furniture' => [
                ['furniture-wardrobe', 'Wardrobes', 'अलमारी'],
                ['furniture-decor', 'Home decor', 'होम डेकोर'],
            ],
            'jobs' => [
                ['job-delivery', 'Delivery & collection', 'डिलीवरी'],
                ['job-driver', 'Driver', 'ड्राइवर'],
                ['job-it', 'IT & software', 'आईटी और सॉफ्टवेयर'],
                ['job-teacher', 'Teacher', 'शिक्षक'],
            ],
            'services' => [
                ['service-education', 'Education & Classes', 'शिक्षा और क्लासेस'],
                ['service-beauty', 'Health & Beauty', 'हेल्थ और ब्यूटी'],
                ['service-repair', 'Electronics repair', 'इलेक्ट्रॉनिक्स रिपेयर'],
                ['service-cleaning', 'Cleaning & Pest control', 'सफाई और पेस्ट कंट्रोल'],
                ['service-renovation', 'Home renovation & painting', 'घर रेनोवेशन और पेंटिंग'],
                ['service-tours', 'Tours & Travel', 'टूर्स और ट्रैवल'],
                ['service-legal', 'Legal & documentation', 'लीगल और डॉक्यूमेंटेशन'],
            ],
        ];

        foreach ([
            ['pets', 'Pets', 'पालतू जानवर', 'PawPrint', '#FFF1E6', 9],
            ['hobbies', 'Books, Sports & Hobbies', 'किताबें, खेल और शौक', 'Guitar', '#EAF4FF', 10],
        ] as [$slug, $en, $hi, $icon, $tint, $order]) {
            Category::query()->updateOrCreate(
                ['slug' => $slug],
                ['parent_id' => null, 'kind' => 'product', 'name_en' => $en, 'name_hi' => $hi, 'icon' => $icon, 'tint' => $tint, 'sort_order' => $order, 'is_active' => true],
            );
        }

        foreach ($more as $parentSlug => $rows) {
            $parent = Category::query()->where('slug', $parentSlug)->first();
            if (! $parent) {
                continue;
            }
            $offset = Category::query()->where('parent_id', $parent->id)->whereNotIn('slug', array_column($rows, 0))->count();
            foreach ($rows as $index => [$slug, $en, $hi]) {
                Category::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'parent_id' => $parent->id,
                        'kind' => $parent->kind ?? 'product',
                        'name_en' => $en,
                        'name_hi' => $hi,
                        'icon' => $parent->icon,
                        'tint' => $parent->tint,
                        'sort_order' => $offset + $index + 1,
                        'is_active' => true,
                    ],
                );
            }
        }

        foreach ($children as $parentSlug => $rows) {
            $parent = Category::query()->where('slug', $parentSlug)->first();
            if (! $parent) {
                continue;
            }
            foreach ($rows as $index => [$slug, $en, $hi]) {
                Category::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'parent_id' => $parent->id,
                        'kind' => $parent->kind ?? 'product',
                        'name_en' => $en,
                        'name_hi' => $hi,
                        'icon' => $parent->icon,
                        'tint' => $parent->tint,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                    ],
                );
            }
        }

        foreach (CatalogTree::trees() as $root => $brands) {
            $brandOrder = 0;
            foreach ($brands as $brand => $models) {
                $brandNode = CatalogNode::query()->updateOrCreate(
                    ['root' => $root, 'parent_id' => null, 'name' => $brand],
                    ['sort_order' => ++$brandOrder],
                );
                $modelOrder = 0;
                foreach ($models as $model => $variants) {
                    $modelNode = CatalogNode::query()->updateOrCreate(
                        ['root' => $root, 'parent_id' => $brandNode->id, 'name' => $model],
                        ['sort_order' => ++$modelOrder],
                    );
                    $variantOrder = 0;
                    foreach ($variants as $variant) {
                        CatalogNode::query()->updateOrCreate(
                            ['root' => $root, 'parent_id' => $modelNode->id, 'name' => $variant],
                            ['sort_order' => ++$variantOrder],
                        );
                    }
                }
            }
        }
    }
}
