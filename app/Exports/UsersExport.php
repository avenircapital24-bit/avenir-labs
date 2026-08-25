<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UsersExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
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
            'Jabatan / Posisi',
            'Status Berlangganan',
            'Masa Aktif Berlangganan',
            'No. HP',
            'Role',
            'Tanggal Pendaftaran'
        ];
    }

    public function map($user): array
    {
        $isSubscriber = isset($user->is_subscriber) && $user->is_subscriber;
        $statusText = $isSubscriber ? 'Premium (Subscriber)' : 'Standard';
        $activationText = !empty($user->email_verified_at) ? 'Aktif (' . date('d-m-Y H:i', strtotime($user->email_verified_at)) . ')' : 'Belum Aktif';
        
        $rolesStr = is_iterable($user->roles) 
            ? implode(', ', is_array($user->roles) ? $user->roles : $user->roles->toArray())
            : (string)($user->roles ?? '-');

        return [
            $user->id,
            $user->name,
            $user->email,
            $activationText,
            $user->position ?: '-',
            $statusText,
            $user->subscription_ends_at ? date('d-m-Y H:i', strtotime($user->subscription_ends_at)) : '-',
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
