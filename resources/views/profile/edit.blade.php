@extends('layout.default')

@section('title', 'Profil - Event Hub')

@php
    $typeLabel = match (true) {
        $user->role === 'admin' => 'Admin',
        $user->role === 'organizer' => 'Penyelenggara',
        $user->participant_type === 'student' => 'Mahasiswa',
        $user->participant_type === 'staff' => 'Dosen dan staf',
        default => 'Umum',
    };
@endphp

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-10 col-lg-7">
            <h1 class="h4 mb-4">Profil</h1>

            <div class="card shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Data diri</h2>

                    <dl class="row mb-0">
                        @if ($user->role === 'organizer')
                            <dt class="col-sm-4">Nama</dt>
                            <dd class="col-sm-8">{{ $user->name }}</dd>
                        @endif
                        <dt class="col-sm-4">Email</dt>
                        <dd class="col-sm-8">{{ $user->email }}</dd>
                        @if ($user->participant_type === 'student')
                            <dt class="col-sm-4">NIM</dt>
                            <dd class="col-sm-8">{{ $user->nim }}</dd>
                        @endif
                        <dt class="col-sm-4">Jenis akun</dt>
                        <dd class="col-sm-8">{{ $typeLabel }}</dd>
                    </dl>

                    @if ($user->role === 'organizer')
                        <p class="text-body-secondary mt-3 mb-0">Nama unit diubah oleh admin.</p>
                    @else
                        <form method="POST" action="{{ route('profile.update') }}" class="mt-3">
                            @csrf
                            @method('PUT')

                            <x-form.group>
                                <x-form.label for="name">Nama</x-form.label>
                                <x-form.input name="name" :value="$user->name" autocomplete="name" required />
                                <x-form.error name="name" />
                            </x-form.group>

                            @if ($user->role === 'participant' && $user->participant_type === 'student')
                                <x-form.group>
                                    <x-form.label for="study_program_id">Program studi</x-form.label>
                                    <select name="study_program_id" id="study_program_id" required
                                        @class(['form-select', 'is-invalid' => $errors->has('study_program_id')])>
                                        <option value="">Pilih program studi</option>
                                        @foreach ($faculties as $faculty)
                                            <optgroup label="{{ $faculty->name }}">
                                                @foreach ($faculty->studyPrograms as $studyProgram)
                                                    <option value="{{ $studyProgram->id }}"
                                                        @selected((string) old('study_program_id', $user->study_program_id) === (string) $studyProgram->id)>
                                                        {{ $studyProgram->name }}
                                                    </option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                    <x-form.error name="study_program_id" />
                                </x-form.group>

                                <x-form.group>
                                    <x-form.label for="batch_year">Angkatan</x-form.label>
                                    <x-form.input name="batch_year" type="number" :value="$user->batch_year" min="2000"
                                        :max="now()->year" required />
                                    <x-form.error name="batch_year" />
                                </x-form.group>
                            @elseif ($user->role === 'participant' && $user->participant_type === 'staff')
                                <x-form.group>
                                    <x-form.label for="unit">Unit</x-form.label>
                                    <x-form.input name="unit" :value="$user->unit" maxlength="255" required />
                                    <x-form.error name="unit" />
                                </x-form.group>
                            @elseif ($user->role === 'participant')
                                <x-form.group>
                                    <x-form.label for="institution">Instansi (opsional)</x-form.label>
                                    <x-form.input name="institution" :value="$user->institution" maxlength="255" />
                                    <x-form.error name="institution" />
                                </x-form.group>
                            @endif

                            <button type="submit" class="btn btn-primary">Simpan profil</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 mb-3">Kata sandi</h2>

                    <form method="POST" action="{{ route('profile.password.update') }}">
                        @csrf
                        @method('PUT')

                        <x-form.group>
                            <x-form.label for="current_password">Kata sandi saat ini</x-form.label>
                            <x-form.input name="current_password" type="password" bag="updatePassword"
                                autocomplete="current-password" required />
                            <x-form.error name="current_password" bag="updatePassword" />
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password">Kata sandi baru</x-form.label>
                            <x-form.input name="password" type="password" bag="updatePassword"
                                autocomplete="new-password" required aria-describedby="passwordHelp" />
                            <x-form.error name="password" bag="updatePassword" />
                            <div id="passwordHelp" class="form-text">15 sampai 64 karakter.</div>
                        </x-form.group>

                        <x-form.group>
                            <x-form.label for="password_confirmation">Konfirmasi kata sandi baru</x-form.label>
                            <x-form.input name="password_confirmation" type="password" bag="updatePassword"
                                autocomplete="new-password" required />
                        </x-form.group>

                        <button type="submit" class="btn btn-primary">Ubah kata sandi</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
