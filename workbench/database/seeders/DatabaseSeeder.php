<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Ssjowowo\FilamentReportSuite\Filament\Actions\ShareAction;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\ReportSchedule;
use Workbench\App\Enums\OrderStatus;
use Workbench\App\Models\Country;
use Workbench\App\Models\Customer;
use Workbench\App\Models\Order;
use Workbench\App\Models\Product;
use Workbench\App\Models\User;

/**
 * Fake sales data and a set of example reports, a dashboard and a schedule.
 *
 * Log in as demo@example.com with the password "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        fake()->seed(2026);
        mt_srand(2026);

        $user = User::query()->create(['name' => 'Demo User', 'email' => 'demo@example.com', 'password' => bcrypt('password')]);
        $sam = User::query()->create(['name' => 'Sam Rivera', 'email' => 'sam@example.com', 'password' => bcrypt('password')]);
        User::query()->create(['name' => 'Alex Morgan', 'email' => 'alex@example.com', 'password' => bcrypt('password')]);

        auth()->setUser($user);

        $this->seedSales();
        $this->seedReports($user);

        Report::query()->where('name', 'Monthly sales')->update(['is_global' => true]);

        foreach (['Top customers', 'Revenue by country and quarter'] as $name) {
            ShareAction::share(Report::query()->where('name', $name)->firstOrFail(), ['recipients' => [['type' => 'user', 'recipient' => $sam->getKey()]]]);
        }

        foreach (Report::query()->orderByDesc('id')->get() as $index => $report) {
            Report::query()->whereKey($report->getKey())->update(['updated_at' => now()->subHours(3 + $index * 19)]);
        }
    }

    private function seedSales(): void
    {
        $countries = collect([
            ['Germany', 'DE', 9], ['France', 'FR', 7], ['United Kingdom', 'GB', 7], ['Spain', 'ES', 5],
            ['Italy', 'IT', 5], ['Netherlands', 'NL', 4], ['Greece', 'GR', 3], ['Poland', 'PL', 3],
        ])->map(fn (array $country): array => ['model' => Country::query()->create(['name' => $country[0], 'code' => $country[1]]), 'weight' => $country[2]]);

        $customers = collect(range(1, 140))->map(function () use ($countries): Customer {
            $company = fake()->company();

            return Customer::query()->create([
                'name' => $company,
                'email' => 'orders@'.str($company)->slug()->limit(20, '').'.example',
                'country_id' => $this->weighted($countries->all())->id,
                'segment' => $this->weighted([['model' => 'Small business', 'weight' => 6], ['model' => 'Mid-market', 'weight' => 3], ['model' => 'Enterprise', 'weight' => 1]]),
                'is_active' => mt_rand(1, 10) > 1,
            ]);
        });

        $products = collect([
            ['Aurora Desk Lamp', 'Lighting', 79], ['Lumen Floor Lamp', 'Lighting', 189], ['Halo Pendant', 'Lighting', 249],
            ['Nordic Oak Desk', 'Furniture', 640], ['Ergo Task Chair', 'Furniture', 420], ['Modular Shelf', 'Furniture', 310],
            ['Walnut Side Table', 'Furniture', 230], ['Wool Throw', 'Textiles', 95], ['Linen Cushion Set', 'Textiles', 65],
            ['Jute Rug', 'Textiles', 280], ['Stoneware Mug Set', 'Kitchen', 48], ['Cast Iron Pan', 'Kitchen', 120],
            ['Chef Knife', 'Kitchen', 150], ['Ceramic Planter', 'Decor', 55], ['Wall Clock', 'Decor', 85], ['Framed Print', 'Decor', 140],
        ])->map(fn (array $product): Product => Product::query()->create(['name' => $product[0], 'category' => $product[1], 'price' => $product[2]]));

        $today = Carbon::parse('2026-12-04');
        $start = $today->copy()->subMonths(23)->startOfMonth();
        $number = 10000;
        $rows = [];

        for ($day = $start->copy(); $day->lte($today); $day->addDay()) {
            $growth = 1 + $start->diffInMonths($day) * 0.06;
            $season = in_array($day->month, [11, 12], true) ? 1.6 : (in_array($day->month, [7, 8], true) ? 0.8 : 1.0);
            $weekend = $day->isWeekend() ? 0.6 : 1.0;
            $count = (int) round(mt_rand(3, 7) * $growth * $season * $weekend);

            for ($i = 0; $i < $count; $i++) {
                $product = $this->weighted($products->map(fn (Product $product): array => ['model' => $product, 'weight' => (int) round(1000 / sqrt((float) $product->price))])->all());
                $quantity = $this->weighted([['model' => 1, 'weight' => 10], ['model' => 2, 'weight' => 4], ['model' => 3, 'weight' => 2], ['model' => 5, 'weight' => 1]]);
                $gross = $product->price * $quantity;
                $discount = mt_rand(1, 10) > 7 ? round($gross * mt_rand(5, 20) / 100, 2) : 0;
                $orderedAt = $day->copy()->setTime(mt_rand(8, 21), mt_rand(0, 59));
                $age = $orderedAt->diffInDays($today);

                $rows[] = [
                    'number' => 'SO-'.$number++,
                    'customer_id' => $customers->random()->id,
                    'product_id' => $product->id,
                    'status' => ($age < 2 ? OrderStatus::Pending : ($age < 6 ? OrderStatus::Paid : (mt_rand(1, 100) <= 4 ? OrderStatus::Refunded : OrderStatus::Shipped)))->value,
                    'channel' => $this->weighted([['model' => 'Online store', 'weight' => 6], ['model' => 'Marketplace', 'weight' => 3], ['model' => 'Retail partner', 'weight' => 2]]),
                    'quantity' => $quantity,
                    'unit_price' => $product->price,
                    'discount' => $discount,
                    'total' => $gross - $discount,
                    'ordered_at' => $orderedAt,
                    'created_at' => $orderedAt,
                    'updated_at' => $orderedAt,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Order::query()->insert($chunk);
        }
    }

    private function seedReports(User $user): void
    {
        $money = ['decimals' => 2, 'prefix' => '€'];

        $lastTwelveMonths = ['field' => 'ordered_at', 'operator' => 'between', 'value' => ['2025-12-01', '2026-11-30']];
        $thisYear = ['field' => 'ordered_at', 'operator' => 'in_period', 'value' => 'this_year'];
        $sold = ['field' => 'status', 'operator' => 'in', 'value' => ['paid', 'shipped']];

        $monthlySales = $this->report($user, 'Monthly sales', 'Paid and shipped orders over the last 12 months.', [
            'type' => 'summary',
            'source' => 'order',
            'groups' => [['field' => 'ordered_at', 'bucket' => 'month', 'label' => 'Month']],
            'aggregates' => [
                ['function' => 'sum', 'field' => 'total', 'label' => 'Revenue', 'format' => $money],
                ['function' => 'count', 'label' => 'Orders'],
                ['function' => 'avg', 'field' => 'total', 'label' => 'Average order', 'format' => $money],
            ],
            'filters' => ['match' => 'all', 'conditions' => [$lastTwelveMonths, $sold]],
            'sorts' => [['field' => 'g0', 'direction' => 'asc']],
            'formatting' => [['column' => 'a0', 'operator' => 'greater_than_or_equal', 'value' => 100000, 'color' => 'success']],
        ]);

        $revenueTrend = $this->report($user, 'Revenue trend', 'Monthly revenue from paid and shipped orders.', [
            'type' => 'summary',
            'source' => 'order',
            'groups' => [['field' => 'ordered_at', 'bucket' => 'month', 'label' => 'Month']],
            'aggregates' => [['function' => 'sum', 'field' => 'total', 'label' => 'Revenue', 'format' => $money]],
            'filters' => ['match' => 'all', 'conditions' => [$lastTwelveMonths, $sold]],
            'sorts' => [['field' => 'g0', 'direction' => 'asc']],
            'chart' => ['type' => 'bar'],
        ]);

        $this->report($user, 'Revenue by country and quarter', 'This year\'s revenue, split by quarter.', [
            'type' => 'pivot',
            'source' => 'order',
            'groups' => [['field' => 'customer.country.name', 'label' => 'Country']],
            'pivot_column' => ['field' => 'ordered_at', 'bucket' => 'quarter'],
            'aggregates' => [['function' => 'sum', 'field' => 'total', 'label' => 'Revenue', 'format' => $money]],
            'filters' => ['match' => 'all', 'conditions' => [$thisYear, $sold]],
            'sorts' => [['field' => 'g0', 'direction' => 'asc']],
        ]);

        $byCategory = $this->report($user, 'Sales by category and channel', null, [
            'type' => 'pivot',
            'source' => 'order',
            'groups' => [['field' => 'product.category', 'label' => 'Category']],
            'pivot_column' => ['field' => 'channel'],
            'aggregates' => [['function' => 'sum', 'field' => 'total', 'label' => 'Revenue', 'format' => $money]],
            'filters' => ['match' => 'all', 'conditions' => [$thisYear, $sold]],
            'chart' => ['type' => 'bar', 'stacked' => true],
        ]);

        $byChannel = $this->report($user, 'Orders by channel', null, [
            'type' => 'summary',
            'source' => 'order',
            'groups' => [['field' => 'channel']],
            'aggregates' => [['function' => 'count', 'label' => 'Orders']],
            'filters' => ['match' => 'all', 'conditions' => [$thisYear]],
            'chart' => ['type' => 'doughnut'],
        ]);

        $topCustomers = $this->report($user, 'Top customers', 'The ten customers with the most revenue this year.', [
            'type' => 'summary',
            'source' => 'order',
            'groups' => [['field' => 'customer.name', 'label' => 'Customer'], ['field' => 'customer.country.name', 'label' => 'Country']],
            'aggregates' => [['function' => 'count', 'label' => 'Orders'], ['function' => 'sum', 'field' => 'total', 'label' => 'Revenue', 'format' => $money]],
            'filters' => ['match' => 'all', 'conditions' => [$thisYear, $sold]],
            'sorts' => [['field' => 'a1', 'direction' => 'desc']],
            'limit' => 10,
        ]);

        $this->report($user, 'Discounted orders', 'Orders with a discount, and how much of the list price it took off.', [
            'source' => 'order',
            'calculations' => [
                ['key' => 'list_price', 'label' => 'List price', 'expression' => '{quantity} * {unit_price}'],
                ['key' => 'discount_rate', 'label' => 'Discount %', 'expression' => 'ROUND({discount} / ({quantity} * {unit_price}) * 100, 1)'],
                ['key' => 'age', 'label' => 'Days ago', 'expression' => 'DAYS_BETWEEN({ordered_at}, TODAY())'],
            ],
            'columns' => [
                ['field' => 'number', 'label' => 'Order'],
                ['field' => 'ordered_at', 'label' => 'Date'],
                ['field' => 'customer.name', 'label' => 'Customer'],
                ['field' => 'product.name', 'label' => 'Product'],
                ['field' => 'calc:list_price', 'format' => $money, 'total' => 'sum'],
                ['field' => 'discount', 'format' => $money, 'total' => 'sum'],
                ['field' => 'calc:discount_rate', 'format' => ['decimals' => 1, 'suffix' => '%']],
                ['field' => 'total', 'format' => $money, 'total' => 'sum'],
            ],
            'filters' => ['match' => 'all', 'conditions' => [
                ['field' => 'discount', 'operator' => 'greater_than', 'value' => 0],
                ['field' => 'ordered_at', 'operator' => 'in_period', 'value' => 'last_30_days'],
            ]],
            'sorts' => [['field' => 'ordered_at', 'direction' => 'desc']],
            'formatting' => [
                ['column' => 'c6', 'operator' => 'greater_than_or_equal', 'value' => 15, 'color' => 'danger'],
                ['column' => 'c6', 'operator' => 'less_than', 'value' => 8, 'color' => 'success'],
            ],
        ]);

        $dashboard = new Dashboard([
            'panel' => 'admin',
            'name' => 'Sales overview',
            'description' => 'Revenue, channels, categories and top customers.',
            'widgets' => [
                ['report_id' => $monthlySales->getKey(), 'display' => 'totals', 'full_width' => true],
                ['report_id' => $revenueTrend->getKey(), 'display' => 'chart', 'full_width' => true],
                ['report_id' => $byChannel->getKey(), 'display' => 'chart'],
                ['report_id' => $byCategory->getKey(), 'display' => 'chart'],
                ['report_id' => $topCustomers->getKey(), 'display' => 'table', 'rows' => 10, 'full_width' => true],
            ],
        ]);
        $dashboard->owner()->associate($user);
        $dashboard->save();

        foreach ([[$monthlySales, 'Monthly sales to finance', 'monthly'], [$topCustomers, 'Weekly top customers', 'weekly']] as [$report, $name, $frequency]) {
            $schedule = new ReportSchedule([
                'report_id' => $report->getKey(),
                'name' => $name,
                'frequency' => $frequency,
                'day_of_week' => 1,
                'day_of_month' => 1,
                'time' => '08:00',
                'timezone' => 'Europe/Berlin',
                'format' => 'xlsx',
                'recipients' => ['users' => [$user->getKey()]],
            ]);
            $schedule->panel = 'admin';
            $schedule->owner()->associate($user);
            $schedule->save();
        }

    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function report(User $owner, string $name, ?string $description, array $definition): Report
    {
        $report = new Report([
            'panel' => 'admin',
            'name' => $name,
            'description' => $description,
            'source' => $definition['source'],
            'definition' => $definition,
        ]);
        $report->owner()->associate($owner);
        $report->save();

        return $report;
    }

    /**
     * @template T
     *
     * @param  list<array{model: T, weight: int}>  $options
     * @return T
     */
    private function weighted(array $options): mixed
    {
        $roll = mt_rand(1, array_sum(array_column($options, 'weight')));

        foreach ($options as $option) {
            if (($roll -= $option['weight']) <= 0) {
                return $option['model'];
            }
        }

        return $options[0]['model'];
    }
}
