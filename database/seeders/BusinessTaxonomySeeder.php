<?php

namespace Database\Seeders;

use App\Models\BusinessCategory;
use App\Models\BusinessType;
use App\Models\CategoryTemplate;
use App\Models\PaymentModeTemplate;
use Illuminate\Database\Seeder;

/** Reference data for the Add-Business form and the defaults copied into a new business. Idempotent. */
class BusinessTaxonomySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Retail & Wholesale' => ['Grocery', 'Clothing', 'Hardware', 'Electronics', 'Pharmacy', 'Supermarket', 'Tuck shop', 'Butchery', 'Bottle store', 'Cellphones & accessories', 'Cosmetics & beauty products', 'Furniture & appliances', 'Auto spares', 'Stationery & books', 'Fuel station', 'Online shop'],
            'Food & Hospitality' => ['Restaurant', 'Bakery', 'Catering', 'Bar & Lounge', 'Fast food & takeaway', 'Coffee shop', 'Hotel & lodge', 'Guest house & B&B', 'Events venue'],
            'Services' => ['Salon & Beauty', 'Repairs', 'Transport', 'Education', 'Consulting', 'Barber shop', 'Cleaning', 'Laundry & dry cleaning', 'Car wash', 'Printing & photocopying', 'IT & software', 'Photography & video', 'Tailoring', 'Security services', 'Legal services', 'Accounting & bookkeeping', 'Estate agent', 'Funeral services'],
            'Agriculture' => ['Crops', 'Livestock', 'Agro-dealer', 'Poultry', 'Horticulture', 'Dairy', 'Piggery', 'Tobacco', 'Fish farming', 'Beekeeping'],
            'Manufacturing' => ['Food processing', 'Garments', 'Furniture', 'Metal fabrication', 'Brick making', 'Soap & detergents', 'Beverages', 'Printing & packaging', 'Plastics'],
            'Health & Wellness' => ['Clinic & surgery', 'Dental', 'Optician', 'Laboratory', 'Gym & fitness', 'Spa & massage', 'Home-based care'],
            'Construction & Property' => ['Building contractor', 'Plumbing', 'Electrical', 'Painting & decorating', 'Landscaping', 'Property rental', 'Property development'],
            'Transport & Logistics' => ['Taxi & kombi', 'Bus service', 'Trucking & haulage', 'Courier & delivery', 'Car hire', 'Driving school'],
            'Education & Childcare' => ['School', 'Creche & daycare', 'Tutoring', 'Training centre', 'College'],
            'Mining' => ['Small-scale mining', 'Quarry', 'Mineral trading'],
            'Creative & Media' => ['Music & entertainment', 'Media & advertising', 'Crafts & art', 'Events & decor', 'Fashion design'],
            'Non-profit & Community' => ['Church', 'NGO', 'Club & association', 'Savings group', 'Burial society'],
            'Other' => [],
        ];

        $sort = 0;

        foreach ($categories as $name => $subs) {
            $category = BusinessCategory::firstOrCreate(['name' => $name], ['sort' => $sort++]);

            foreach ($subs as $i => $sub) {
                $category->subcategories()->firstOrCreate(['name' => $sub], ['sort' => $i]);
            }
        }

        // Categories added later land after "Other" on an existing database: keep "Other" last.
        BusinessCategory::query()->where('name', 'Other')->update(['sort' => BusinessCategory::query()->where('name', '!=', 'Other')->max('sort') + 1]);

        foreach (['Retailer', 'Distributor', 'Manufacturer', 'Service provider', 'Trader', 'Other'] as $i => $name) {
            BusinessType::firstOrCreate(['name' => $name], ['sort' => $i]);
        }

        if (CategoryTemplate::query()->doesntExist()) {
            foreach ([
                ['Sales', 'in'], ['Services income', 'in'], ['Other income', 'in'],
                ['Stock purchases', 'out'], ['Rent', 'out'], ['Salaries & wages', 'out'], ['Transport', 'out'],
                ['Utilities', 'out'], ['Airtime & data', 'out'], ['Owner drawings', 'out'], ['Other expenses', 'out'],
            ] as $i => [$name, $kind]) {
                CategoryTemplate::create(['name' => $name, 'kind' => $kind, 'sort' => $i]);
            }
        }

        // Industry presets: extra categories copied into a new business of that type (on top of the general ones above).
        $presets = [
            'Retail & Wholesale' => ['in' => ['Wholesale sales', 'Delivery fees', 'Lay-by payments'], 'out' => ['Packaging', 'Shop supplies', 'Licences & permits', 'Security', 'Stock losses & damages', 'Customer refunds', 'Bank & card charges', 'Advertising']],
            'Food & Hospitality' => ['in' => ['Food sales', 'Drink sales', 'Catering income', 'Accommodation income', 'Event bookings'], 'out' => ['Ingredients', 'Cooking gas & fuel', 'Kitchen supplies', 'Licences & permits', 'Drinks stock', 'Cleaning supplies', 'Linen & laundry', 'Equipment repairs']],
            'Services' => ['in' => ['Service fees', 'Deposits received', 'Consulting fees', 'Commission income', 'Call-out fees'], 'out' => ['Tools & equipment', 'Supplies', 'Marketing', 'Licences & permits', 'Subcontractors', 'Professional fees', 'Software subscriptions', 'Equipment repairs']],
            'Agriculture' => ['in' => ['Crop sales', 'Livestock sales', 'Produce sales', 'Milk sales', 'Egg sales', 'Contract farming payments'], 'out' => ['Seeds', 'Fertiliser', 'Chemicals & pesticides', 'Animal feed', 'Veterinary', 'Farm labour', 'Irrigation & water', 'Chicks & breeding stock', 'Fuel & machinery', 'Equipment hire', 'Packaging & bags', 'Transport to market']],
            'Manufacturing' => ['in' => ['Product sales', 'Wholesale orders', 'Custom orders', 'Scrap sales'], 'out' => ['Raw materials', 'Machinery repairs', 'Packaging', 'Factory utilities', 'Casual labour', 'Equipment purchases', 'Delivery costs', 'Safety gear']],
            'Health & Wellness' => ['in' => ['Consultation fees', 'Treatment fees', 'Medical aid claims', 'Membership fees'], 'out' => ['Medical supplies', 'Medicines', 'Equipment & maintenance', 'Professional licences', 'Laboratory fees', 'Cleaning & waste disposal']],
            'Construction & Property' => ['in' => ['Contract payments', 'Deposits received', 'Labour charges', 'Rent received'], 'out' => ['Building materials', 'Equipment hire', 'Subcontractors', 'Casual labour', 'Fuel & machinery', 'Site security', 'Licences & permits', 'Property maintenance', 'Rates & levies']],
            'Transport & Logistics' => ['in' => ['Fares', 'Delivery fees', 'Hire income', 'Haulage income'], 'out' => ['Fuel', 'Vehicle repairs & servicing', 'Tyres', 'Tollgates', 'Vehicle licences & insurance', 'Parking & rank fees', 'Fines & penalties']],
            'Education & Childcare' => ['in' => ['School fees', 'Registration fees', 'Tuition fees', 'Exam fees', 'Uniform sales'], 'out' => ['Teaching materials', 'Stationery', 'Meals', 'Exam board fees', 'Cleaning supplies', 'Furniture & equipment']],
            'Mining' => ['in' => ['Mineral sales', 'Ore sales'], 'out' => ['Drilling & blasting', 'Fuel & machinery', 'Equipment hire', 'Claim fees', 'Royalties & levies', 'Safety gear', 'Casual labour', 'Water pumping']],
            'Creative & Media' => ['in' => ['Performance fees', 'Event bookings', 'Advertising income', 'Royalties', 'Commissions'], 'out' => ['Equipment', 'Studio hire', 'Software subscriptions', 'Printing', 'Marketing', 'Decor & props']],
            'Non-profit & Community' => ['in' => ['Tithes & offerings', 'Donations', 'Grants', 'Membership subscriptions', 'Fundraising'], 'out' => ['Programme costs', 'Outreach & charity', 'Venue hire', 'Stipends & allowances', 'Events', 'Bank charges']],
        ];

        foreach ($presets as $categoryName => $kinds) {
            $categoryId = BusinessCategory::query()->where('name', $categoryName)->value('id');

            if ($categoryId === null) {
                continue;
            }

            $sort = 100;

            foreach ($kinds as $kind => $names) {
                foreach ($names as $name) {
                    CategoryTemplate::firstOrCreate(['business_category_id' => $categoryId, 'name' => $name], ['kind' => $kind, 'sort' => $sort++]);
                }
            }
        }

        if (PaymentModeTemplate::query()->doesntExist()) {
            foreach (['Cash', 'Bank', 'EcoCash', 'OneMoney', 'Card', 'Other'] as $i => $name) {
                PaymentModeTemplate::create(['name' => $name, 'sort' => $i]);
            }
        }
    }
}
