<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Izzi only: menu types with cashier incentive, platform price tiers and the
 * fields printed on the new receipt. Additive and safe to resume.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('izzi_menus', function (Blueprint $t) {
            if (!Schema::hasColumn('izzi_menus', 'menu_type')) $t->string('menu_type', 16)->default('snack');
            if (!Schema::hasColumn('izzi_menus', 'incentive_amount')) $t->unsignedBigInteger('incentive_amount')->nullable();
        });

        if (!Schema::hasTable('izzi_settings')) Schema::create('izzi_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary(); $t->text('value');
            $t->foreignId('updated_by')->nullable()->constrained('master_users'); $t->timestamp('updated_at')->nullable();
        });
        DB::table('izzi_settings')->insertOrIgnore(['key' => 'incentive_default', 'value' => '500', 'updated_at' => now()]);

        if (!Schema::hasTable('izzi_price_channels')) Schema::create('izzi_price_channels', function (Blueprint $t) {
            $t->id(); $t->string('code', 30)->unique(); $t->string('name', 60);
            $t->unsignedInteger('markup_basis_points')->default(0); // 2000 = 20%
            $t->unsignedBigInteger('markup_fixed')->default(0);
            $t->boolean('is_platform')->default(false); $t->boolean('is_active')->default(true); $t->unsignedInteger('sort')->default(0);
            $t->foreignId('updated_by')->nullable()->constrained('master_users'); $t->timestamps();
        });
        foreach ([
            ['dine_in', 'Dine-In', 0, 0, false, 1], ['take_away', 'Take Away', 0, 0, false, 2],
            ['gofood', 'GoFood', 2000, 1000, true, 3], ['grabfood', 'GrabFood', 3000, 0, true, 4], ['shopeefood', 'ShopeeFood', 2500, 0, true, 5],
        ] as [$code, $name, $bp, $fixed, $platform, $sort]) {
            DB::table('izzi_price_channels')->insertOrIgnore(['code' => $code, 'name' => $name, 'markup_basis_points' => $bp, 'markup_fixed' => $fixed,
                'is_platform' => $platform, 'is_active' => true, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now()]);
        }

        if (!Schema::hasTable('izzi_menu_channel_prices')) Schema::create('izzi_menu_channel_prices', function (Blueprint $t) {
            $t->id(); $t->foreignId('menu_id')->constrained('izzi_menus'); $t->string('channel_code', 30);
            $t->unsignedBigInteger('price'); $t->timestamps();
            $t->unique(['menu_id', 'channel_code']);
        });

        Schema::table('izzi_sales', function (Blueprint $t) {
            if (!Schema::hasColumn('izzi_sales', 'order_type')) $t->string('order_type', 30)->default('dine_in');
            if (!Schema::hasColumn('izzi_sales', 'table_number')) $t->string('table_number', 20)->nullable();
            if (!Schema::hasColumn('izzi_sales', 'subtotal')) $t->unsignedBigInteger('subtotal')->nullable();
            if (!Schema::hasColumn('izzi_sales', 'discount')) $t->unsignedBigInteger('discount')->default(0);
            if (!Schema::hasColumn('izzi_sales', 'payment_method')) $t->string('payment_method', 30)->nullable();
        });
        DB::table('izzi_sales')->whereNull('subtotal')->update(['subtotal' => DB::raw('total')]);
        DB::table('izzi_sales')->whereNull('payment_method')->where('payment_type', 'transfer')->update(['payment_method' => 'transfer']);

        Schema::table('izzi_sale_lines', function (Blueprint $t) {
            if (!Schema::hasColumn('izzi_sale_lines', 'base_price')) $t->unsignedBigInteger('base_price')->nullable();
            if (!Schema::hasColumn('izzi_sale_lines', 'menu_type')) $t->string('menu_type', 16)->default('snack');
            if (!Schema::hasColumn('izzi_sale_lines', 'incentive_per_unit')) $t->unsignedBigInteger('incentive_per_unit')->default(0);
        });
        DB::table('izzi_sale_lines')->whereNull('base_price')->update(['base_price' => DB::raw('price')]);

        if (!$this->hasIndex('izzi_sale_lines', 'izzi_sale_lines_menu_type_index')) Schema::table('izzi_sale_lines', fn (Blueprint $t) => $t->index('menu_type'));
        if (!$this->hasIndex('izzi_sales', 'izzi_sales_created_by_created_at_index')) Schema::table('izzi_sales', fn (Blueprint $t) => $t->index(['created_by', 'created_at']));
        if (!$this->hasIndex('izzi_sales', 'izzi_sales_order_type_created_at_index')) Schema::table('izzi_sales', fn (Blueprint $t) => $t->index(['order_type', 'created_at']));
    }

    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] === $name);
    }

    public function down(): void
    {
        // Idempotent so an interrupted rollback can be run again.
        Schema::dropIfExists('izzi_menu_channel_prices');
        Schema::dropIfExists('izzi_price_channels');
        Schema::dropIfExists('izzi_settings');
        if ($this->hasIndex('izzi_sale_lines', 'izzi_sale_lines_menu_type_index')) Schema::table('izzi_sale_lines', fn (Blueprint $t) => $t->dropIndex('izzi_sale_lines_menu_type_index'));
        $lineColumns = array_values(array_filter(['base_price', 'menu_type', 'incentive_per_unit'], fn ($c) => Schema::hasColumn('izzi_sale_lines', $c)));
        if ($lineColumns) Schema::table('izzi_sale_lines', fn (Blueprint $t) => $t->dropColumn($lineColumns));
        // MySQL lets the composite index serve the created_by foreign key; give the key its own index back first.
        if (!$this->hasIndex('izzi_sales', 'izzi_sales_created_by_foreign')) Schema::table('izzi_sales', fn (Blueprint $t) => $t->index('created_by', 'izzi_sales_created_by_foreign'));
        foreach (['izzi_sales_created_by_created_at_index', 'izzi_sales_order_type_created_at_index'] as $index)
            if ($this->hasIndex('izzi_sales', $index)) Schema::table('izzi_sales', fn (Blueprint $t) => $t->dropIndex($index));
        $saleColumns = array_values(array_filter(['order_type', 'table_number', 'subtotal', 'discount', 'payment_method'], fn ($c) => Schema::hasColumn('izzi_sales', $c)));
        if ($saleColumns) Schema::table('izzi_sales', fn (Blueprint $t) => $t->dropColumn($saleColumns));
        $menuColumns = array_values(array_filter(['menu_type', 'incentive_amount'], fn ($c) => Schema::hasColumn('izzi_menus', $c)));
        if ($menuColumns) Schema::table('izzi_menus', fn (Blueprint $t) => $t->dropColumn($menuColumns));
    }
};
