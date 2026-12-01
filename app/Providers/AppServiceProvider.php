<?php

namespace App\Providers;

use App\Models\Wad;
use App\Observers\WadObserver;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\License;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Wad::observe(WadObserver::class);

        $this->configureOpenApi();
    }

    /** Extra details for the generated OpenAPI spec at /docs/api.json. */
    private function configureOpenApi(): void
    {
        Scramble::configure()
            // The API is public: say so explicitly rather than leaving security undefined.
            ->withOperationTransformers(function (Operation $operation) {
                $operation->security = [];
            })
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->info->setLicense(new License('MIT', 'MIT'));
            });
    }
}
