<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Semua kolomnya ditulis sebagai teks, jadi nomor HP tetap berawalan 0 dan nama tampil apa adanya */
class UsersExport extends StringValueBinder implements WithCustomValueBinder, FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    protected $usersCollection;

    public function __construct($usersCollection)
    {
        $this->usersCollection = $usersCollection;
    }

    public function collection()
    {
        return $this->usersCollection;
    }

    public function headings(): array
    {
        return [
            'ID User',
            'Nama Lengkap',
            'Alamat Email',
            'Status Aktivasi',
            'Jenis Akses',
            'Paket Berlangganan',
            'Durasi Paket',
            'Berakhir Pada',
            'No. HP',
            'Role',
            'Tanggal Pendaftaran'
        ];
    }

    public function map($user): array
    {
        $isSubscriber = isset($user->is_subscriber) && $user->is_subscriber;
        $isTrial = ($user->subscription_package_id ?? null) === 'trial';
        $statusText = $isTrial ? 'Trial' : ($isSubscriber ? 'Subscriber' : 'Gratis');
        $activationText = !empty($user->email_verified_at) ? 'Aktif (' . date('d-m-Y H:i', strtotime($user->email_verified_at)) . ')' : 'Belum Aktif';
        $packageName = $isTrial
            ? 'Trial Gratis'
            : ($user->subscription_package_name ?? $user->subscription_package_id ?? '-');
        $packageDuration = $isTrial
            ? '7 hari'
            : ($user->subscription_period_text ?? (!empty($user->subscription_duration_days) ? $user->subscription_duration_days . ' hari' : '-'));
        
        $rolesStr = is_iterable($user->roles) 
            ? implode(', ', is_array($user->roles) ? $user->roles : $user->roles->toArray())
            : (string)($user->roles ?? '-');

        return [
            $user->id,
            $user->name,
            $user->email,
            $activationText,
            $statusText,
            $packageName,
            $packageDuration,
            $user->subscription_ends_at ? date('d-m-Y H:i', strtotime($user->subscription_ends_at)) : 'Akses tanpa batas',
            $user->phone_number ?: '-',
            $rolesStr ?: '-',
            $user->created_at ? date('d-m-Y H:i', strtotime($user->created_at)) : '-'
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']]],
        ];
    }
}
