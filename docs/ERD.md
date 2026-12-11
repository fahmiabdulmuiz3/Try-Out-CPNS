# Arsitektur & ERD — CPNS SMART

## Entity Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o| participant_profiles : has
    users ||--o{ questions : creates
    users ||--o{ exam_sessions : takes
    users ||--o{ exam_results : earns
    users ||--o{ certificates : receives
    users ||--o{ activity_logs : generates
    users ||--o{ question_imports : uploads

    categories ||--o{ subcategories : contains
    categories ||--o{ questions : classifies
    subcategories ||--o{ questions : groups

    questions ||--|{ question_options : has
    questions ||--o| question_discussions : has
    questions ||--o{ tryout_package_questions : included_in

    tryout_packages ||--o{ tryout_package_questions : contains
    tryout_packages ||--o{ exam_sessions : hosts
    tryout_packages ||--o{ exam_results : evaluates
    tryout_packages ||--o{ certificates : certifies

    exam_sessions ||--o{ participant_answers : records
    exam_sessions ||--o| exam_results : produces
    questions ||--o{ participant_answers : answered_in
    question_options ||--o{ participant_answers : selected_in

    exam_results ||--o| certificates : issues
```

## Ringkasan Alur Sistem

1. **Autentikasi & RBAC**: `users` menyimpan akun `admin` dan `peserta` dengan `password_hash()` (bcrypt/argon2), token `remember_me` aman (`selector` + hashed `validator`), serta proteksi brute-force di `login_attempts`.
2. **Bank Soal & Import File**: `categories` (`TWK`, `TIU`, `TKP`) dan `subcategories` mengelompokkan `questions`, 5 `question_options` (dengan `is_correct` untuk TWK/TIU dan `score_weight` 1–5 untuk TKP), serta `question_discussions`. Admin dapat mengunggah file soal (CSV, XLSX, JSON, TXT) yang dicatat pada `question_imports`.
3. **Paket Try Out**: `tryout_packages` menentukan kuota soal per kategori (`twk_count`, `tiu_count`, `tkp_count`), durasi, jadwal, pengacakan, mode rilis pembahasan, mode sertifikat, dan ambang batas passing grade.
4. **Simulasi CAT**: `exam_sessions` menyimpan `started_at`, `expires_at` (server-side), dan `question_order_json`. Setiap jawaban disimpan otomatis ke `participant_answers`.
5. **Penilaian Otomatis & Kelulusan**: Saat ujian selesai (atau waktu habis), transaksi database menghitung skor TWK (`benar × 5`), TIU (`benar × 5`), TKP (`jumlah bobot pilihan`), dan memeriksa kelulusan setiap kategori secara terpisah (`TWK >= 65`, `TIU >= 80`, `TKP >= 166`) sebelum menyimpan ke `exam_results` dan menerbitkan `certificates` jika memenuhi syarat.
