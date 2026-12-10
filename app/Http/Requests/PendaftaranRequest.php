<?php

namespace App\Http\Requests;

use App\Models\DokumenPengajuan;
use App\Models\ProgramMagang;
use App\Support\AturanKataSandi;
use App\Support\Captcha;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PendaftaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $program = $this->route('program');
        if (! $program instanceof ProgramMagang) {
            $program = ProgramMagang::find($program);
        }

        $alasan = $program ? $program->alasanTidakBisaDaftar() : 'Pendaftaran ditutup.';
        if ($alasan) {
            throw new HttpResponseException(
                redirect()->route('informasi-program')->with('gagal', $alasan)
            );
        }
    }

    public function rules(): array
    {
        $program = $this->route('program');
        if (! $program instanceof ProgramMagang) {
            $program = ProgramMagang::find($program);
        }

        $rules = [
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:pengguna,email'],
            'password' => AturanKataSandi::aturan(),
            'password_confirmation' => ['required', 'string'],
            'no_hp' => ['required', 'string', 'max:30'],
            'nomor_induk_pendidikan' => ['required', 'string', 'max:40'],
            'institusi_asal' => ['required', 'string', 'max:180'],
            'jurusan_prodi' => ['required', 'string', 'max:150'],
            'dokumen' => ['required', 'array'],
        ] + Captcha::aturan('pendaftaran');

        if ($program) {
            foreach ($program->syaratDokumenProgram as $syarat) {
                $mimes = DokumenPengajuan::getMimesUntukSyarat($syarat->nama_syarat);
                $ruleSyarat = ['file', "mimes:{$mimes}", 'max:' . DokumenPengajuan::MAKS_UKURAN_KB];
                if ($syarat->wajib) {
                    array_unshift($ruleSyarat, 'required');
                } else {
                    array_unshift($ruleSyarat, 'nullable');
                }
                $rules["dokumen.{$syarat->id_syarat}"] = $ruleSyarat;
            }
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $program = $this->route('program');
            if (! $program instanceof ProgramMagang) {
                $program = ProgramMagang::find($program);
            }

            $nim = trim((string) $this->input('nomor_induk_pendidikan'));
            if ($program && $nim !== '') {
                $sudahTerdaftar = \App\Models\CalonPeserta::where('nomor_induk_pendidikan', $nim)
                    ->whereHas('pengajuan', fn ($q) => $q->where('id_program', $program->id_program))
                    ->exists();

                if ($sudahTerdaftar) {
                    $validator->errors()->add(
                        'nomor_induk_pendidikan',
                        'NIM / Nomor Induk Pendidikan ini sudah terdaftar pada program magang yang sama.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return AturanKataSandi::pesan() + Captcha::pesan() + [
            'email.unique' => 'Email sudah terdaftar atau sudah mendaftar pada program ini.',
            'email.email' => 'Format email tidak valid.',
            'dokumen.*.mimes' => 'Format berkas tidak sesuai.',
            'dokumen.*.max' => 'Ukuran berkas melebihi 2 MB.',
            'dokumen.*.file' => 'Format berkas tidak sesuai.',
            'dokumen.*.required' => 'Dokumen persyaratan belum lengkap.',
            'dokumen.required' => 'Data atau dokumen belum lengkap.',
            'required' => ':attribute wajib diisi.',
        ];
    }

    public function attributes(): array
    {
        $attributes = [
            'nama_lengkap' => 'Nama lengkap',
            'email' => 'Email',
            'password' => 'Kata sandi',
            'password_confirmation' => 'Konfirmasi kata sandi',
            'no_hp' => 'Nomor HP',
            'nomor_induk_pendidikan' => 'NIM / Nomor Induk Pendidikan',
            'institusi_asal' => 'Institusi asal',
            'jurusan_prodi' => 'Program studi',
            'dokumen' => 'Dokumen persyaratan',
        ];

        $program = $this->route('program');
        if (! $program instanceof ProgramMagang) {
            $program = ProgramMagang::find($program);
        }

        if ($program) {
            foreach ($program->syaratDokumenProgram as $syarat) {
                $attributes["dokumen.{$syarat->id_syarat}"] = $syarat->nama_syarat;
            }
        }

        return $attributes;
    }
}
