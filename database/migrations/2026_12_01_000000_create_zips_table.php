<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A zip is one idgames upload (e.g. levels/doom2/megawads/scythe.zip). It is the
 * unit people download and the idgames .txt describes; the .wad files inside it
 * hang off it. Zips with no .wad (pk3/pk7 packages etc.) are kept, unanalysed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zips', function (Blueprint $table) {
            $table->id();

            // Location: "doom2/megawads/scythe" is unique; "scythe" is the short name
            // people use (not unique across idgames directories).
            $table->string('path')->unique();
            $table->string('directory')->index();
            $table->string('name')->index(); // lowercase
            $table->string('filename'); // as on idgames, e.g. "Scythe.zip"
            $table->string('iwad')->nullable();

            // What's inside: "wad" (has .wad files), "pk3" (pk3/pk7/pke/ipk3, no .wad) or "other".
            $table->string('kind')->nullable()->index();
            $table->unsignedSmallInteger('wad_count')->default(0);
            $table->json('contents')->nullable(); // [{path, size}]

            // The zip file itself.
            $table->unsignedBigInteger('size')->nullable();
            $table->char('md5', 32)->nullable()->index();
            $table->char('sha1', 40)->nullable()->index();
            $table->unsignedBigInteger('file_mtime')->nullable(); // to skip unchanged zips on re-runs

            // From the idgames .txt that ships in the zip.
            $table->string('textfile_name')->nullable();
            $table->text('title')->nullable();
            $table->text('author')->nullable();
            $table->text('release_date')->nullable();
            $table->text('description')->nullable();
            $table->json('textfile')->nullable(); // every parsed field

            $table->timestamp('analysed_at')->nullable();
            $table->timestamp('wads_analysed_at')->nullable();
            $table->timestamps();

            $table->index(['updated_at', 'id']); // sync feed ordering
        });

        Schema::table('wads', function (Blueprint $table) {
            $table->foreignId('zip_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('path_in_zip')->nullable()->after('zip_id'); // original case, e.g. "SCYTHE.WAD"
            $table->boolean('is_primary')->default(false)->after('path_in_zip');
            $table->unsignedBigInteger('size')->nullable()->after('is_primary');
            $table->char('md5', 32)->nullable()->index()->after('size');
            $table->char('sha1', 40)->nullable()->index()->after('md5');
        });
    }

    public function down(): void
    {
        Schema::table('wads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('zip_id');
            $table->dropIndex(['md5']);
            $table->dropIndex(['sha1']);
            $table->dropColumn(['path_in_zip', 'is_primary', 'size', 'md5', 'sha1']);
        });

        Schema::dropIfExists('zips');
    }
};
