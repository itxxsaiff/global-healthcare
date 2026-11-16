{{-- Optional in-clinic practice (Details step). Separate form so it never blocks the main details. --}}
@php
    $max = \App\Models\PractitionerProfile::MAX_CLINICS;
    $rows = collect(old('clinics', $profile->clinics ?? []))->map(fn ($r) => [
        'name' => (string) ($r['name'] ?? ''), 'city' => (string) ($r['city'] ?? ''),
        'days' => array_map('intval', (array) ($r['days'] ?? [])), 'from' => (string) ($r['from'] ?? ''), 'to' => (string) ($r['to'] ?? ''),
    ])->values();
    $clinicErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'clinics'))->map(fn ($m) => $m[0]);
    $placeholderCity = $profile->city?->name ?: 'e.g. Rawalpindi';
@endphp
<section id="clinics" class="card-soft p-4 mt-4"
         x-data="{ rows: @js($rows), errors: @js($clinicErrors), max: {{ $max }},
                   add() { if (this.rows.length < this.max) this.rows.push({ name: '', city: '', days: [], from: '', to: '' }) },
                   err(i, f) { return this.errors['clinics.' + i + '.' + f] ?? null } }">
    <div class="d-flex gap-3 mb-3">
        <span class="icon-tile sm tone-sky"><i class="ri-hospital-line fs-5"></i></span>
        <div>
            <h2 class="h5 mb-1">In-clinic practice <span class="badge rounded-pill text-bg-light border fw-medium align-middle ms-1">Optional</span></h2>
            <p class="small text-muted mb-0">Do you also see patients in person? Add the hospital or clinic, with your days and timing, and it will show on your public profile. Leave this empty if you only consult online.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('practitioner.clinics.update') }}">
        @csrf @method('PUT')
        {{-- Always send the field, so removing every row clears the list. --}}
        <input type="hidden" name="clinics" value="" x-bind:disabled="rows.length > 0">

        @error('clinics')<div class="alert alert-danger small py-2">{{ $message }}</div>@enderror

        <template x-for="(row, i) in rows" :key="i">
            <div class="clinic-row">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small fw-semibold text-muted" x-text="'Location ' + (i + 1)"></span>
                    <button type="button" class="btn btn-link btn-sm text-danger p-0" @click="rows.splice(i, 1)"><i class="ri-delete-bin-line"></i> Remove</button>
                </div>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label" :for="'clinic-name-' + i">Hospital or clinic</label>
                        <input class="form-control" :class="err(i, 'name') && 'is-invalid'" :id="'clinic-name-' + i" :name="'clinics[' + i + '][name]'" x-model="row.name" maxlength="120" placeholder="e.g. Ayaz Memorial Hospital">
                        <div class="invalid-feedback" x-text="err(i, 'name')"></div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" :for="'clinic-city-' + i">City or area</label>
                        <input class="form-control" :class="err(i, 'city') && 'is-invalid'" :id="'clinic-city-' + i" :name="'clinics[' + i + '][city]'" x-model="row.city" maxlength="80" placeholder="{{ $placeholderCity }}">
                        <div class="invalid-feedback" x-text="err(i, 'city')"></div>
                    </div>
                    <div class="col-12">
                        <span class="form-label d-block">Days</span>
                        <div class="day-pick">
                            @foreach (\App\Models\PractitionerProfile::WEEKDAYS as $num => $day)
                                <input type="checkbox" value="{{ $num }}" :id="'clinic-' + i + '-d{{ $num }}'" :name="'clinics[' + i + '][days][]'" x-model.number="row.days">
                                <label :for="'clinic-' + i + '-d{{ $num }}'">{{ $day }}</label>
                            @endforeach
                        </div>
                        <div class="invalid-feedback d-block" x-show="err(i, 'days')" x-text="err(i, 'days')"></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" :for="'clinic-from-' + i">From</label>
                        <input type="time" class="form-control" :class="err(i, 'from') && 'is-invalid'" :id="'clinic-from-' + i" :name="'clinics[' + i + '][from]'" x-model="row.from" step="300">
                        <div class="invalid-feedback" x-text="err(i, 'from')"></div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" :for="'clinic-to-' + i">To</label>
                        <input type="time" class="form-control" :class="err(i, 'to') && 'is-invalid'" :id="'clinic-to-' + i" :name="'clinics[' + i + '][to]'" x-model="row.to" step="300">
                        <div class="invalid-feedback" x-text="err(i, 'to')"></div>
                    </div>
                </div>
            </div>
        </template>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
            <button type="button" class="btn btn-paper" @click="add()" x-show="rows.length < max">
                <i class="ri-add-line"></i> <span x-text="rows.length ? 'Add another location' : 'Add a hospital or clinic'"></span>
            </button>
            <span class="small text-muted" x-show="rows.length >= max" x-cloak>You can add up to {{ $max }} locations.</span>
            <button class="btn btn-primary ms-auto" x-show="rows.length || {{ $profile->clinics ? 'true' : 'false' }}">Save in-clinic details</button>
        </div>
    </form>
</section>
