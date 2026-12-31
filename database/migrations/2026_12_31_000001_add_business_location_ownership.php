<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->foreignId('consolidated_into_id')->nullable()->constrained('businesses')->nullOnDelete();
        });
        Schema::table('business_locations', function (Blueprint $table) {
            $table->string('website')->nullable();
            $table->string('public_email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('hours')->nullable();
        });
        Schema::table('business_claims', function (Blueprint $table) {
            $table->json('branch_scope')->nullable();
            $table->foreignId('awarded_business_id')->nullable()->constrained('businesses')->nullOnDelete();
        });

        DB::table('business_claims')->where('status', 'pending')->chunkById(100, function ($claims) {
            $branches = DB::table('business_locations')->whereIn('business_id', $claims->pluck('business_id'))
                ->where('location_status', '!=', 'closed')->orderBy('id')->get()->groupBy('business_id');
            foreach ($claims as $claim) {
                $scope = $branches->get($claim->business_id, collect())
                    ->filter(fn ($branch) => ! $claim->created_at || ! $branch->created_at || $branch->created_at <= $claim->created_at)
                    ->map(fn ($branch) => [
                        'id' => (int) $branch->id, 'location_id' => (int) $branch->location_id, 'address' => $branch->address,
                    ])->values();
                DB::table('business_claims')->where('id', $claim->id)->update(['branch_scope' => $scope->toJson(JSON_THROW_ON_ERROR)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('business_claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('awarded_business_id');
            $table->dropColumn('branch_scope');
        });
        Schema::table('business_locations', fn (Blueprint $table) => $table->dropColumn(['website', 'public_email', 'phone', 'hours']));
        Schema::table('businesses', fn (Blueprint $table) => $table->dropConstrainedForeignId('consolidated_into_id'));
    }
};
