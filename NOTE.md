BK
1. Surat izin santri berlaku sesuai waktu efektif yang sudah diset DOK atau KAMTIB. Jadi, setiap harinya, selama perizinan masih berada dalam rentang tanggal efektif perizinan yang diberikan, jangan buatkan record baru. Jika tanggal perizinan sudah melebihi, cukup ubah status surat izinnya. Sesuaikan juga efektif surat izinnya jika ada perpanjangan.
2. Tambahkan filter berdasakan status cetak surat.


KAMTIB
1. Tambahkan fitur export pelanggaran pada halaman Pelanggaran. Data yang dicatat dikelompokkan berdasarkan santri dengan attribute history perizinan dan pelanggaran santri yang berkaitan
2. Pada halaman Perpanjangan izin, data direcord dan dikelompokkan berdasarkan perizinan dengan detail perpanjangan dalam modal detail
3. Pada halaman Perpanjangan izin, tambahkan logic user tidak bisa menverifikasi selesai pelanggaran kecuali santri sudah Kembali (Hanya menverisikasi selesai, untuk verifikasi dispensasi tetap bisa). Lalu, User juga bisa merolback status jika ada kesalahan. 
4. Di Detail & Verifikasi Izin, Pengurus Kamtib juga bisa mengubah Tanggal Akhir (Walaupun sudah diset oleh Pengurus DOK)



Umum
1. Berikan tanda pada row perizinan yang sudah mencapai tanggal perpanjangan dan disort paling atas untuk Admin, DOK, dan KAMTIB.
2. Berikan tanda pada row perizinan yang sudah melebihi tanggal efektif dan belum ada perpanjangan serta disort paling atas untuk Admin, DOK, dan KAMTIB.
3. Di halaman perimission-extension, saya mendapat pesan "Spatie\Enum\Laravel\Exceptions\NotNullableEnumField
vendor\spatie\laravel-enum\src\Exceptions\NotNullableEnumField.php:11
Field regulation_status on model App\Models\SantriPermission is not nullable"
4. Dihalaman Santri, berikan fitur untuk klik row. Jika diklik, nanti akan memunculkan sebuah modal yang menampilkan riwayat perizinan Santri selama satu tahun, lengkap dengan perpanjangan dan pelanggaran serta status setiap pelanggaran.
5. Tambahkan kolom No untuk setiap tabel Data Master. 