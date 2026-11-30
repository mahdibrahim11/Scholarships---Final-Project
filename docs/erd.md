# Final ERD (generated from the finished database; v1.0)

23 tables, 29 foreign keys. The picture is `docs/erd_final.png` (also `erd_final.svg`). The diagram below is the same thing as text: paste it into https://mermaid.live to edit or re-export.
It was produced by reading `information_schema` of a database built from `sql/001_schema.sql`, so it matches the schema exactly. If the schema changes, rebuild it by reading `information_schema` the same way, or redraw from the table groups below.

```mermaid
erDiagram
  categories ||--o{ scholarship_categories : has
  fields_of_study ||--o{ profile_interests : has
  fields_of_study ||--o{ scholarship_fields : has
  grade_levels ||--o{ scholarship_grades : has
  grade_levels ||--o{ student_profiles : has
  import_batches ||--o{ import_staging_rows : has
  import_batches ||--o{ scholarships : has
  national_themes ||--o{ scholarships : has
  national_themes ||--o{ student_assignments : has
  provider_types ||--o{ providers : has
  providers ||--o{ scholarships : has
  roles ||--o{ users : has
  scholarships ||--o{ saved_scholarships : has
  scholarships ||--o{ scholarship_categories : has
  scholarships ||--o{ scholarship_fields : has
  scholarships ||--o{ scholarship_grades : has
  states ||--o{ scholarships : has
  states ||--o{ student_assignments : has
  states ||--o{ student_profiles : has
  student_assignments ||--o{ import_batches : has
  student_assignments ||--o{ scholarships : has
  student_profiles ||--o{ profile_interests : has
  student_profiles ||--o{ saved_scholarships : has
  users ||--o{ audit_log : has
  users ||--o{ import_batches : has
  users ||--o{ scholarships : has
  users ||--o{ student_profiles : has
  audit_log {
    bigint id PK
    int user_id FK
    varchar action
    varchar entity_type
    bigint entity_id
    longtext details
    timestamp created_at
  }
  categories {
    smallint id PK
    varchar name UK
  }
  contact_messages {
    int id PK
    varchar name
    varchar email
    varchar subject
    text message
    timestamp created_at
  }
  fields_of_study {
    smallint id PK
    varchar name UK
  }
  grade_levels {
    tinyint grade PK
    varchar label
    enum school_level
  }
  import_batches {
    int id PK
    varchar source_file_name
    smallint student_assignment_id FK
    int uploaded_by FK
    timestamp uploaded_at
    enum status
    datetime committed_at
    datetime rolled_back_at
    int rows_total
    int rows_ready
    int rows_warning
    int rows_duplicate
    int rows_error
  }
  import_staging_rows {
    bigint id PK
    int batch_id FK
    int source_row
    longtext raw_json
    longtext cleaned_json
    enum status
    longtext messages_json
    varchar url_key
  }
  login_attempts {
    bigint id PK
    varchar email_key
    varchar ip
    tinyint succeeded
    timestamp attempted_at
  }
  national_themes {
    tinyint id PK
    varchar name UK
  }
  profile_interests {
    int profile_id PK,FK
    smallint field_id PK,FK
  }
  providers {
    int id PK
    varchar name
    varchar name_key UK
    tinyint provider_type_id FK
    varchar website
    timestamp created_at
  }
  provider_types {
    tinyint id PK
    varchar name UK
  }
  roles {
    tinyint id PK
    varchar name UK
  }
  saved_scholarships {
    int id PK
    int profile_id FK
    int scholarship_id FK
    enum app_status
    timestamp saved_at
    timestamp status_updated_at
  }
  scholarships {
    int id PK
    varchar name
    int provider_id FK
    varchar official_url
    varchar url_key
    varchar active_url_key UK
    varchar discovery_source
    char state_code FK
    enum scope
    tinyint national_theme_id FK
    enum school_level
    decimal award_min
    decimal award_max
    int num_awards
    enum renewable
    decimal max_potential_value
    date open_date
    date deadline
    tinyint is_rolling
    text residency_requirement
    decimal min_gpa
    enum need_required
    enum essay_required
    enum recommendation_required
    enum transcript_required
    enum community_service_required
    enum leadership_required
    text other_requirements
    varchar application_method
    date verification_date
    int verified_by FK
    text notes
    smallint contributing_student_id FK
    int import_batch_id FK
    enum status
    int created_by FK
    int updated_by FK
    timestamp created_at
    timestamp updated_at
  }
  scholarship_categories {
    int scholarship_id PK,FK
    smallint category_id PK,FK
  }
  scholarship_fields {
    int scholarship_id PK,FK
    smallint field_id PK,FK
  }
  scholarship_grades {
    int scholarship_id PK,FK
    tinyint grade PK,FK
  }
  search_log {
    bigint id PK
    char state_code
    tinyint grade
    smallint field_id
    timestamp searched_at
  }
  states {
    char code PK
    varchar name UK
  }
  student_assignments {
    smallint id PK
    varchar last_name
    varchar first_name
    char state_code FK
    varchar state_range
    tinyint national_theme_id FK
    varchar national_range
  }
  student_profiles {
    int id PK
    int owner_user_id FK
    varchar display_name
    tinyint grade FK
    char state_code FK
    timestamp created_at
  }
  users {
    int id PK
    tinyint role_id FK
    varchar email UK
    varchar password_hash
    varchar display_name
    tinyint is_active
    tinyint must_change_password
    int session_version
    datetime last_login_at
    timestamp created_at
    timestamp updated_at
  }
```

Table groups
- **People and access:** `roles`, `users`, `login_attempts`, `audit_log`
- **Families:** `student_profiles`, `profile_interests`, `saved_scholarships`
- **Scholarship data:** `scholarships`, `providers`, `provider_types`, `scholarship_grades`, `scholarship_categories`, `scholarship_fields`
- **Reference lists:** `states`, `grade_levels`, `categories`, `fields_of_study`, `national_themes`
- **Import pipeline:** `student_assignments`, `import_batches`, `import_staging_rows`
- **Standalone:** `contact_messages`, `search_log`

Design choices to defend in your presentation:
- `scholarships.active_url_key` is a generated column that is NULL for archived rows, so MySQL's UNIQUE index enforces "unique among active records" (MySQL has no partial unique index).
- `school_level` is stored but always derived from `scholarship_grades` when saving, so the two cannot disagree.
- `student_assignments` lets the import check theme and sponsor-letter range, and fills in the national theme.
- `saved_scholarships` ties a *profile* (not a user) to a scholarship, so a parent's children each keep their own list; every profile id is checked against the signed-in owner (Iteration 8).
- `login_attempts` also holds the rate-limit counters (rows with `email_key` starting `rl:`) so no extra table or cache server is needed (Iteration 9).
- `import_staging_rows` keeps the raw and cleaned JSON of every uploaded row, which is what makes review, commit and roll back possible.
