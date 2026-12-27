<?php

use App\Models\VerificationRequest;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F17: NID numbers are encrypted, including the ones already saved. The
     * same number encrypts differently each time, so nid_hash (a keyed
     * fingerprint) is what finds an NID used on two accounts.
     */
    public function up(): void
    {
        Schema::table('verification_requests', function (Blueprint $table) {
            $table->text('nid_number')->change();
            $table->string('nid_hash', 64)->nullable()->after('nid_number')->index();
        });

        DB::table('verification_requests')->select('id', 'nid_number')->eachById(function (object $row) {
            DB::table('verification_requests')->where('id', $row->id)->update([
                'nid_number' => Crypt::encryptString($row->nid_number),
                'nid_hash' => VerificationRequest::hashNid($row->nid_number),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('verification_requests')->select('id', 'nid_number')->eachById(function (object $row) {
            DB::table('verification_requests')->where('id', $row->id)->update([
                'nid_number' => Crypt::decryptString($row->nid_number),
            ]);
        });

        Schema::table('verification_requests', function (Blueprint $table) {
            $table->dropIndex(['nid_hash']);
            $table->dropColumn('nid_hash');
            $table->string('nid_number', 17)->change();
        });
    }
};
