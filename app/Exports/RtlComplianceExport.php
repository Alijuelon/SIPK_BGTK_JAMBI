<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class RtlComplianceExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    /** @param  Collection<int, \stdClass>  $rows */
    public function __construct(private Collection $rows) {}

    /** @return Collection<int, mixed> */
    public function collection(): Collection
    {
        return $this->rows;
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return [
            'Nama Peserta',
            'Email',
            'Kelas',
            'Status',
            'Tenggat',
            'Tanggal Kirim',
            'Terlambat',
            'Skor',
            'Penilai',
            'Umpan Balik',
            'Jumlah Bukti',
        ];
    }

    /** @return array<int, mixed> */
    public function map($row): array
    {
        return [
            $row->participant_name,
            $row->participant_email,
            $row->class_name ?? '-',
            $row->state_label,
            $row->due_date ?? '-',
            $row->submitted_at ?? '-',
            $row->is_late ? 'Ya' : 'Tidak',
            $row->score !== null ? (float) $row->score : '-',
            $row->grader_name ?? '-',
            $row->feedback ?? '',
            $row->attachments_count ?? 0,
        ];
    }
}
