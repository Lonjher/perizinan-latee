1. Jika DOK menambahkan perizinan santri dengan data Tidak pulang, data langsung aktif tanpa verifiaksi KAMTIB. Intinya, verifikasi KAMTIB diperlukan ketika santri pulang.
2. Finish perizinan masih tidak berfungsi, walaupun sudah finish perizinan masih aktif. Itu membuat surat izin masih valid.
3. Idempotensi data di halaman tambah perizinan (User tidak menambahkan perizinan santri jika data sudah ada)
4. Pembagian Permission dan policy termasuk juga pembagian hak akses penambahan perizinan santri untuk DOK (hany santri sakit tidak santri izin non sakit) dan KAMTIB (hanya untuk santri izin non sakit tidak santri sakit). Skema permission dan policynya kira-kira seperti ini
Admin = Semua akses seperti sekarang
DOK:
1. Melihat dan manambahkan perizinan santri sakit tidak untuk santri non sakit
2. Melihat perpanjangan izin dan tidak bisa menambah dan apa-apa (hanya melihat)
3. Melihat surat izin dan tidak bisa menambah dan apa-apa (hanya melihat)
4. Melihat pelanggaran
5. bisa melihat lembaga formal, kelas, area, dan santri tapi tidak bisa CRUD apapun
6. tidak bisa melihat jenis izin (hanya untuk Kamtib)
7. bisa melihat jenis layanan dan anamnesa dan dapat CRUD

KAMTIB:
1. Melihat dan manambahkan perizinan santri non sakit tidak untuk santri sakit
2. Melihat perpanjangan izin dan bisa CRUD
3. Melihat surat izin dan tidak bisa menambah dan apa-apa (hanya melihat)
4. Melihat pelanggaran
5. bisa melihat lembaga formal, kelas, area, dan santri tapi tidak bisa CRUD apapun
6. bisa melihat jenis izin dan CRUD
7. tidak bisa melihat jenis layanan dan anamnesa dan dapat CRUD

BK:
1. Melihat perizinan santri sakit ataupun non sakit tapi tidak bisa CRUD
2. Melihat perpanjangan izin dan tidak bisa CRUD (hanya melihat)
3. Melihat surat izin dan bisa menambah dan CURD
4. Melihat pelanggaran
5. bisa melihat lembaga formal, kelas, area, dan santri tapi tidak bisa CRUD apapun
6. tidak bisa melihat jenis izin (hanya untuk Kamtib)
7. tidak bisa melihat jenis layanan dan anamnesa (hanya untuk DOK)

custom pagination
4. Tes otomatisasi pelanggaran untuk semua maam pelanggaran masing-masing
5. Custom select
6. 
7. 