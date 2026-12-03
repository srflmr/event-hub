# Contributing

Panduan ini menjelaskan cara bekerja di repo Event Hub, dari persiapan sampai *pull request* (PR) di-*merge*. Setiap anggota mengerjakan area fiturnya sendiri, dan nilai kontribusi dibaca dari riwayat GitHub, jadi ikuti langkah ini dengan teliti.

## 1. Persiapan (sekali saja)

1. Terima undangan *collaborator* dari email GitHub atau dari <https://github.com/srflmr/event-hub/invitations>.
2. Samakan identitas Git dengan akun GitHub. Email ini **harus** email yang terdaftar di akun GitHub Anda. Jika berbeda, *commit* tidak tercatat sebagai kontribusi Anda.
   ```bash
   git config --global user.name "Nama Lengkap"
   git config --global user.email "email-akun-github@contoh.com"
   git config --global user.email   # cek hasilnya
   ```
3. Pastikan Git versi 2.42 atau lebih baru (`git --version`). Repo ini memakai format *hash* SHA-256. Cukup *clone* seperti biasa, karena Git otomatis mengikuti format repo. Gunakan Git dari terminal, sebab tool Git bawaan IDE atau GitHub Desktop yang memakai Git versi lama bisa gagal.
4. *Clone* repo dan jalankan proyek sesuai [SETUP.md](SETUP.md).
   ```bash
   git clone https://github.com/srflmr/event-hub.git
   cd event-hub
   ```

## 2. Alur kerja setiap fitur

`main` diproteksi: tidak bisa di-*push* langsung, tidak bisa di-*force push*, dan tidak bisa dihapus. Semua perubahan masuk lewat PR.

```bash
# 1. Ambil main terbaru
git switch main
git pull

# 2. Buat branch baru dari main
git switch -c feature/nama-fitur      # perbaikan bug: fix/nama-bug

# 3. Kerjakan, lalu commit per perubahan kecil
git status
git add <file>
git commit -m "feat: add event registration form"

# 4. Kirim branch ke GitHub
git push -u origin feature/nama-fitur
```

5. Buka repo di GitHub, klik **Compare & pull request**, pastikan arahnya `main` ← `feature/nama-fitur`, lalu buat PR.
6. Periksa daftar perubahan di tab **Files changed**. Jika sudah benar, klik **Merge pull request** dengan pilihan **Create a merge commit**.
7. Jangan hapus branch di GitHub. Branch disimpan sebagai riwayat pekerjaan. Cukup bersihkan branch di komputer:
   ```bash
   git switch main
   git pull
   git branch -d feature/nama-fitur
   ```

Setiap anggota me-*merge* PR miliknya sendiri. Jangan me-*merge* PR anggota lain.

## 3. Nama branch

| Awalan | Dipakai untuk | Contoh |
| --- | --- | --- |
| `feature/` | Fitur baru | `feature/event-registration` |
| `fix/` | Perbaikan bug | `fix/quota-check` |

Gunakan huruf kecil dan tanda hubung, dalam bahasa Inggris.

## 4. Pesan commit

Format: `<type>: <ringkasan>`

| Type | Dipakai untuk |
| --- | --- |
| `feat` | Fitur baru |
| `fix` | Perbaikan bug |
| `docs` | Dokumentasi |
| `test` | Menambah atau mengubah test |
| `refactor` | Merapikan kode tanpa mengubah perilaku |
| `chore` | Konfigurasi, dependensi, dan hal teknis lain |

Aturan:

- Bahasa Inggris, kalimat perintah (*imperative mood*): `add`, bukan `added` atau `adds`.
- Maksimal 72 karakter, tanpa titik di akhir.
- Satu *commit* untuk satu perubahan logis.
- Tanpa baris `Co-Authored-By` atau atribusi lain.

Contoh yang baik:

```text
feat: add attendance code form
fix: block registration when quota is full
test: cover event policy for organizers
docs: add mailtrap step to setup guide
```

Contoh yang perlu dihindari: `update`, `fix bug`, `wip`, `final revisi`.

## 5. Sebelum membuka PR

1. Ambil perubahan terbaru dari `main` ke branch Anda:
   ```bash
   git switch main && git pull
   git switch feature/nama-fitur
   git merge main
   ```
2. Jalankan pemeriksaan:
   ```bash
   php artisan test
   composer audit
   ```
3. Buka halaman yang Anda ubah di *browser* dan pastikan tampil benar.

## 6. Mengatasi *conflict*

*Conflict* muncul jika Anda dan anggota lain mengubah baris yang sama.

1. Jalankan `git status` untuk melihat berkas yang bermasalah.
2. Buka berkas itu dan cari tanda `<<<<<<<`, `=======`, `>>>>>>>`.
3. Pilih atau gabungkan isi yang benar, lalu hapus ketiga tanda tersebut.
4. Simpan, lalu jalankan:
   ```bash
   git add <file>
   git commit
   ```

Jika *conflict* menyangkut area anggota lain, tanyakan dulu di grup sebelum memilih isinya.

## 7. Migration dan ERD

- Migration harus sama persis dengan ERD. PR yang mengubah migration wajib memperbarui ERD di FigJam pada PR yang sama.
- Migration yang sudah masuk `main` tidak boleh diubah. Buat migration baru untuk perubahan berikutnya.

## 8. Keamanan

- Jangan pernah meng-*commit* `.env`, *password*, kredensial Mailtrap, atau *token* API.
- `.gitignore` hanya berlaku untuk berkas yang belum pernah di-*commit*. Jika berkas rahasia terlanjur masuk, keluarkan dari repo lalu ganti rahasianya:
  ```bash
  git rm --cached <file>
  git commit -m "chore: stop tracking <file>"
  ```
- Jangan menambah paket Composer tanpa kesepakatan tim.

## 9. Memakai AI *assistant*

- Semua AI *assistant* wajib mengikuti [AGENTS.md](AGENTS.md).
- Anda bertanggung jawab atas setiap perubahan yang dibuat AI. Baca dan pahami kodenya sebelum *commit*.
- Jangan menempelkan isi `.env`, *password*, atau *token* ke AI.
- Folder dan berkas lokal AI sudah diabaikan oleh `.gitignore`, jadi tidak ikut ter-*commit*.

## 10. Masalah umum

| Masalah | Solusi |
| --- | --- |
| `rejected ... (fetch first)` saat *push* | Jalankan `git pull` di branch Anda, selesaikan *conflict* bila ada, lalu *push* lagi. |
| *Push* ke `main` ditolak | Benar, `main` diproteksi. Buat branch baru dan buka PR. |
| *Commit* tidak muncul di grafik kontribusi | Email `git config user.email` berbeda dengan email akun GitHub. Samakan untuk *commit* berikutnya. |
| Terlanjur *commit* di `main` lokal | Jalankan `git switch -c feature/nama-fitur` untuk memindahkan pekerjaan ke branch baru, lalu `git switch main` dan `git reset --hard origin/main`. |
