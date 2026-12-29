<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class GraduationRecapExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    private int $index = 0;

    public function __construct(private Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Peserta',
            'Email',
            'Status Kepesertaan',
            'Kehadiran (%)',
            'Pre-test',
            'Post-test',
            'Rata-rata Tugas',
            'Nilai Akhir',
            'Rekomendasi Sistem',
            'Alasan Rekomendasi',
            'Keputusan Kelulusan',
            'Override',
            'Alasan Keputusan',
            'Status Finalisasi',
            'Nomor Sertifikat',
            'Status TTE',
        ];
    }

    public function map(mixed $row): array
    {
        $this->index++;
        $reasons = is_array($row['recommendation_reasons'] ?? null)
            ? implode('; ', $row['recommendation_reasons'])
            : '';

        return [
            $this->index,
            $row['name'] ?? '-',
            $row['email'] ?? '-',
            $row['application_status'] ?? '-',
            $row['attendance_pct'] ?? 0,
            $row['pre_test_score'] ?? '-',
            $row['post_test_score'] ?? '-',
            $row['task_average'] ?? '-',
            $row['final_score'] ?? '-',
            ($row['system_recommendation'] ?? '') === 'passed' ? 'Lulus' : (($row['system_recommendation'] ?? '') === 'failed' ? 'Tidak Lulus' : '-'),
            $reasons !== '' ? $reasons : '-',
            match ($row['result'] ?? null) {
                'passed' => 'Lulus',
                'failed' => 'Tidak Lulus',
                default => 'Belum Ditetapkan',
            },
            ! empty($row['is_override']) ? 'Ya' : 'Tidak',
            $row['override_reason'] ?? $row['reason'] ?? '-',
            ! empty($row['is_finalized']) ? 'Final' : 'Draft',
            $row['document_number'] ?? '-',
            $row['tte_status_label'] ?? '-',
        ];
    }
}
