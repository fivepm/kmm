<?php

declare(strict_types=1);

namespace App\Services;

final class WaTemplateDefaults
{
    public const JENIS_PENGINGAT = [
        'event.pengingat',
        'form.pengingat_deadline',
    ];

    /**
     * @return array<string, array{
     *   nama: string,
     *   deskripsi: string,
     *   penerima: array<int, string>,
     *   aktif: int,
     *   hari_sebelum: ?int,
     *   placeholders: array<int, string>,
     *   isi: string
     * }>
     */
    public static function all(): array
    {
        return [
            'izin.disetujui' => [
                'nama' => 'Izin Disetujui',
                'deskripsi' => 'Dikirim saat izin pengajian rutin disetujui oleh pengurus.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => null,
                'placeholders' => ['nama_peserta', 'nama_event', 'tanggal_event', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Izin Anda untuk {nama_event} ({tanggal_event}) telah disetujui. Terima kasih. - {nama_web}",
            ],
            'izin.ditolak' => [
                'nama' => 'Izin Ditolak',
                'deskripsi' => 'Dikirim saat permohonan izin ditolak beserta alasan penolakan.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => null,
                'placeholders' => ['nama_peserta', 'nama_event', 'tanggal_event', 'alasan_penolakan', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Izin Anda untuk {nama_event} ({tanggal_event}) belum dapat disetujui. Alasan: {alasan_penolakan}. Silakan hubungi pengurus bila ada pertanyaan. - {nama_web}",
            ],
            'event.pengingat' => [
                'nama' => 'Pengingat Event',
                'deskripsi' => 'Dikirim H-n sebelum event berstatus terbuka dimulai.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => 1,
                'placeholders' => ['nama_peserta', 'nama_event', 'jenis_event', 'tanggal_event', 'lokasi', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Pengingat: {nama_event} akan dilaksanakan pada {tanggal_event} di {lokasi}. Semoga dapat hadir. - {nama_web}",
            ],
            'form.pengingat_deadline' => [
                'nama' => 'Pengingat Deadline Form',
                'deskripsi' => 'Dikirim H-n sebelum deadline form event besar bagi peserta yang belum mengisi.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => 1,
                'placeholders' => ['nama_peserta', 'nama_event', 'deadline_form', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Form konfirmasi {nama_event} akan ditutup pada {deadline_form}. Mohon segera mengisinya di aplikasi. - {nama_web}",
            ],
            'shodaqoh.dikonfirmasi' => [
                'nama' => 'Shodaqoh Dikonfirmasi',
                'deskripsi' => 'Dikirim saat bendahara mengonfirmasi shodaqoh kas atau shodaqoh event.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => null,
                'placeholders' => ['nama_peserta', 'nominal', 'metode', 'tujuan_shodaqoh', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Shodaqoh Anda sebesar {nominal} melalui {metode} untuk {tujuan_shodaqoh} telah dikonfirmasi bendahara. Jazakumullahu khairan. - {nama_web}",
            ],
            'foto.disetujui' => [
                'nama' => 'Pergantian Foto Disetujui',
                'deskripsi' => 'Dikirim saat permohonan pergantian foto peserta disetujui.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => null,
                'placeholders' => ['nama_peserta', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Permohonan pergantian foto Anda telah disetujui. - {nama_web}",
            ],
            'foto.ditolak' => [
                'nama' => 'Pergantian Foto Ditolak',
                'deskripsi' => 'Dikirim saat permohonan pergantian foto peserta ditolak beserta alasannya.',
                'penerima' => ['peserta'],
                'aktif' => 1,
                'hari_sebelum' => null,
                'placeholders' => ['nama_peserta', 'alasan_penolakan', 'nama_web'],
                'isi' => "Assalamu'alaikum {nama_peserta}. Permohonan pergantian foto Anda belum dapat disetujui. Alasan: {alasan_penolakan}. Silakan ajukan kembali dengan foto yang sesuai. - {nama_web}",
            ],
            'presensi.alpa' => [
                'nama' => 'Pemberitahuan Alpa',
                'deskripsi' => 'Dikirim ke orang tua setelah sesi selesai dan peserta tercatat alpa otomatis.',
                'penerima' => ['ayah', 'ibu'],
                'aktif' => 0,
                'hari_sebelum' => null,
                'placeholders' => ['nama_peserta', 'nama_ayah', 'nama_ibu', 'nama_event', 'tanggal_event', 'nama_web'],
                'isi' => "Assalamu'alaikum. Kami informasikan bahwa {nama_peserta} tercatat tidak hadir pada {nama_event} ({tanggal_event}). Mohon konfirmasinya kepada pengurus bila ada kendala. - {nama_web}",
            ],
        ];
    }

    public static function exists(string $jenis): bool
    {
        return array_key_exists($jenis, self::all());
    }

    /** @return array<string, mixed>|null */
    public static function get(string $jenis): ?array
    {
        $all = self::all();
        return $all[$jenis] ?? null;
    }

    /** @return array<int, string> */
    public static function placeholders(string $jenis): array
    {
        $def = self::get($jenis);
        return $def !== null ? $def['placeholders'] : [];
    }

    public static function isReminder(string $jenis): bool
    {
        return in_array($jenis, self::JENIS_PENGINGAT, true);
    }

    /** @return array<string, string> */
    public static function sampleData(): array
    {
        return [
            'nama_peserta' => 'Ahmad Fauzi',
            'nama_ayah' => 'Bapak Abdullah',
            'nama_ibu' => 'Ibu Aminah',
            'nama_event' => 'Pengajian Rutin Malam Ahad',
            'jenis_event' => 'rutin',
            'tanggal_event' => '2026-12-20 19:30:00',
            'deadline_form' => '2026-12-19 21:00:00',
            'lokasi' => 'Masjid Baitul Makmur',
            'alasan_penolakan' => 'Foto kurang jelas / buram',
            'nominal' => '50000',
            'metode' => 'qris',
            'tujuan_shodaqoh' => 'Kas KMM Desa',
            'nama_web' => 'KMM Desa Contoh',
        ];
    }
}
