<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\EmailTemplate;
use App\Services\VoucherService;
use Illuminate\Database\Seeder;

/**
 * Optional sample data: 4 brands with SAMPLE voucher codes and 3 email templates.
 *   php artisan db:seed --class=DemoSeeder
 * The codes are NOT real vouchers — remove these brands before going live.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (Brand::exists()) {
            $this->command->info('Brands already exist — sample data skipped.');
            return;
        }

        $brands = [
            ['Amazon', 'Shopping', 'India', '#f59e0b', [500, 1000, 2000]],
            ['Flipkart', 'Shopping', 'India', '#2874f0', [500, 1000]],
            ['Myntra', 'Fashion', 'India', '#e91e63', [500, 1000]],
            ['Swiggy', 'Food & dining', 'India', '#fc8019', [250, 500]],
            ['Noon', 'Shopping', 'United Arab Emirates', '#e6b800', [500, 1000]],
            ['Carrefour', 'Groceries', 'United Arab Emirates', '#0e4da4', [500, 1000]],
            ['Walmart', 'Shopping', 'United States', '#0071ce', [1000, 2000]],
            ['Starbucks', 'Food & dining', 'United States', '#00704a', [500, 1000]],
            ['Tesco', 'Groceries', 'United Kingdom', '#00539f', [500, 1000]],
            ['Marks & Spencer', 'Fashion', 'United Kingdom', '#1f3d2b', [1000, 2000]],
            ['Grab', 'Travel', 'Singapore', '#00b14f', [500, 1000]],
            ['FairPrice', 'Groceries', 'Singapore', '#d81f26', [500, 1000]],
            ['Woolworths', 'Groceries', 'Australia', '#178841', [1000, 2000]],
            ['JB Hi-Fi', 'Electronics', 'Australia', '#c9a400', [1000, 2000]],
        ];
        foreach ($brands as [$name, $category, $country, $color, $amounts]) {
            $brand = Brand::create([
                'name' => $name, 'category' => $category, 'country' => $country, 'color' => $color,
                'terms' => "Use this code at checkout on the $name app or website.\nSAMPLE DATA — not a real voucher.",
            ]);
            $lines = [];
            foreach ($amounts as $amount) {
                for ($i = 0; $i < 5; $i++) {
                    $lines[] = "$amount,SAMPLE-" . strtoupper(substr($name, 0, 3)) . "-$amount-" . strtoupper(bin2hex(random_bytes(3))) . ',' . random_int(1000, 9999) . ',' . date('Y-m-d', strtotime('+1 year'));
                }
            }
            VoucherService::addBrandCodes($brand->id, implode("\n", $lines));
        }

        $templates = [
            ['Birthday wishes', 'Happy Birthday {{employee_name}}! A gift from {{company_name}}', "Hi {{employee_name}},\n\nWishing you a very happy birthday! {{company_name}} has sent you a Giftkoo voucher worth {{amount}}.\n\n{{message}}"],
            ['Festive greetings', 'Festive wishes from {{company_name}}', "Hi {{employee_name}},\n\nWarm wishes to you and your family this {{occasion}}. Please enjoy this Giftkoo voucher worth {{amount}} from {{company_name}}.\n\n{{message}}"],
            ['Thank you', 'Thank you, {{employee_name}}!', "Hi {{employee_name}},\n\nThank you for your great work. Here is a Giftkoo voucher worth {{amount}} from {{company_name}}.\n\n{{message}}"],
        ];
        foreach ($templates as [$name, $subject, $body]) {
            EmailTemplate::create(['name' => $name, 'subject' => $subject, 'body' => $body]);
        }

        $this->command->info('Sample brands, SAMPLE voucher stock (not real codes) and 3 email templates added.');
    }
}
