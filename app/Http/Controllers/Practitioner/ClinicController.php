<?php

namespace App\Http\Controllers\Practitioner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Practitioner\ClinicsRequest;
use Illuminate\Http\RedirectResponse;

/** Optional "In-clinic" details shown on the public profile. No re-verification needed. */
class ClinicController extends Controller
{
    public function update(ClinicsRequest $request): RedirectResponse
    {
        $rows = collect($request->validated('clinics'))->map(fn (array $r) => [
            'name' => $r['name'],
            'city' => $r['city'],
            'days' => collect($r['days'])->map(fn ($d) => (int) $d)->sort()->values()->all(),
            'from' => $r['from'],
            'to' => $r['to'],
        ])->values()->all();

        $request->user()->practitionerProfile->forceFill(['clinics' => $rows ?: null])->save();

        return redirect()->to(route('practitioner.onboarding.show', ['step' => 'details']).'#clinics')
            ->with('success', $rows ? 'In-clinic details saved. They now show on your public profile.' : 'In-clinic details removed from your profile.');
    }
}
