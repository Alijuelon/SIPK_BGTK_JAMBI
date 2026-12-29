<?php

namespace App\Services;

use App\Http\Resources\ProgramResource;
use App\Models\Activity;
use App\Support\LocalDate;
use Illuminate\Support\Facades\DB;

final class PublicHomeService
{
    public function __construct(
        private PublicProgramService $programs,
        private PublicAnnouncementService $announcements,
    ) {}

    /** @return array<string, mixed> */
    public function data(): array
    {
        $programs = $this->programs->openPrograms(3)->map(function (Activity $activity) {
            $resource = (new ProgramResource($activity))->resolve();

            return [
                'id' => $resource['id'],
                'title' => $resource['title'],
                'mode' => $resource['mode'],
                'date' => $resource['date'],
                'quota' => $resource['quota'].' peserta',
                'status' => $resource['status'] === 'dibuka' ? 'Pendaftaran dibuka' : ucfirst((string) $resource['status']),
            ];
        })->all();

        return [
            'programs' => $programs,
            'stats' => $this->stats(),
            'announcements' => $this->announcements->latest(3)->map(fn ($item) => [
                'id' => $item->id,
                'title' => $item->title,
                'date' => LocalDate::short($item->published_at),
            ])->all(),
            'steps' => ['Buat akun', 'Lengkapi data', 'Ikuti pelatihan', 'Dapatkan sertifikat'],
            'faqs' => [
                ['question' => 'Siapa yang dapat mendaftar?', 'answer' => 'Guru dan tenaga kependidikan sesuai sasaran program yang dibuka.'],
                ['question' => 'Bagaimana cara mengecek sertifikat?', 'answer' => 'Masukkan nomor sertifikat pada kotak cek sertifikat.'],
                ['question' => 'Apakah pendaftaran berbayar?', 'answer' => 'Tidak. Pendaftaran program melalui sistem ini tidak dipungut biaya.'],
            ],
        ];
    }

    /** @return array<int, array{label: string, value: string}> */
    private function stats(): array
    {
        $published = Activity::query()
            ->where('approval_status', 'approved')
            ->whereIn('status', ['open', 'ongoing', 'completed']);

        $programCount = (clone $published)->count();
        $regionCount = (clone $published)->distinct()->count('region');

        $servedGtk = DB::table('applications')
            ->whereIn('status', ['selected', 'active_participant', 'passed'])
            ->distinct()
            ->count('user_id');

        $graduations = DB::table('graduation_results')
            ->selectRaw("count(*) as total, sum(case when result = 'passed' then 1 else 0 end) as passed")
            ->first();
        $totalGraduations = (int) ($graduations->total ?? 0);
        $passed = (int) ($graduations->passed ?? 0);
        $graduationRate = $totalGraduations > 0 ? (int) round($passed / $totalGraduations * 100).'%' : '0%';

        return [
            ['label' => 'Program terlaksana', 'value' => number_format($programCount, 0, ',', '.')],
            ['label' => 'GTK terlayani', 'value' => number_format((int) $servedGtk, 0, ',', '.')],
            ['label' => 'Kabupaten/kota', 'value' => number_format((int) $regionCount, 0, ',', '.')],
            ['label' => 'Tingkat kelulusan', 'value' => $graduationRate],
        ];
    }
}
