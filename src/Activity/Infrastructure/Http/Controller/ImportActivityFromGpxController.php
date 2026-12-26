<?php

declare(strict_types=1);

namespace Cadence\Activity\Infrastructure\Http\Controller;

use Cadence\Activity\Infrastructure\Gpx\GpxActivityImporter;
use Cadence\Shared\Application\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

final class ImportActivityFromGpxController
{
    public function __construct(
        private readonly GpxActivityImporter $importer,
        private readonly TenantContext $tenantContext,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate([
            'gpx' => ['required', 'file', 'max:8192'],
        ]);

        try {
            $result = $this->importer->import((string) file_get_contents($request->file('gpx')->getRealPath()), $this->tenantContext->current());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['gpx' => $e->getMessage()]);
        } catch (Throwable $e) {
            return back()->withErrors(['gpx' => 'Import impossible : '.$e->getMessage()]);
        }

        if (! $result['imported']) {
            return back()->with('status', 'Cette activité est déjà importée.');
        }

        return redirect()->route('activities.show', $result['activityId'])->with('status', 'Activité importée depuis le GPX.');
    }
}
