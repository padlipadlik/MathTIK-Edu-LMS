-- ============================================================================
-- MathTIK Edu LMS — Skema Lengkap PostgreSQL + Supabase Auth + RLS Policies
-- Jalankan seluruh skrip ini di Supabase Dashboard -> SQL Editor
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. PROFILES (Terhubung ke Supabase Auth auth.users)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.profiles (
    id UUID PRIMARY KEY REFERENCES auth.users(id) ON DELETE CASCADE,
    username TEXT NOT NULL UNIQUE,
    full_name TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    role TEXT NOT NULL DEFAULT 'siswa' CHECK (role IN ('admin', 'guru', 'wali_kelas', 'siswa')),
    avatar_url TEXT,
    bio TEXT,
    xp INTEGER NOT NULL DEFAULT 0 CHECK (xp >= 0),
    level INTEGER NOT NULL DEFAULT 1 CHECK (level >= 1),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_profiles_role ON public.profiles(role);
CREATE INDEX IF NOT EXISTS idx_profiles_xp_leaderboard ON public.profiles(xp DESC, level DESC);

-- Helper Role untuk RLS (SECURITY DEFINER agar bebas rekursi policy)
CREATE OR REPLACE FUNCTION public.current_user_role()
RETURNS TEXT
LANGUAGE SQL
STABLE
SECURITY DEFINER
SET search_path = public
AS $$
    SELECT role FROM public.profiles WHERE id = auth.uid() LIMIT 1;
$$;

-- Trigger otomatis membuat baris profiles saat user Sign Up di Supabase Auth
CREATE OR REPLACE FUNCTION public.handle_new_user()
RETURNS TRIGGER
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public
AS $$
DECLARE
    v_role TEXT;
    v_username TEXT;
    v_full_name TEXT;
BEGIN
    v_role := COALESCE(NEW.raw_user_meta_data->>'role', 'siswa');
    IF v_role NOT IN ('guru', 'wali_kelas', 'siswa') THEN
        v_role := 'siswa';
    END IF;

    v_username := COALESCE(
        NULLIF(TRIM(NEW.raw_user_meta_data->>'username'), ''),
        SPLIT_PART(NEW.email, '@', 1) || '_' || SUBSTR(NEW.id::TEXT, 1, 6)
    );
    v_full_name := COALESCE(
        NULLIF(TRIM(NEW.raw_user_meta_data->>'full_name'), ''),
        v_username
    );

    INSERT INTO public.profiles (id, username, full_name, email, role, xp, level)
    VALUES (NEW.id, v_username, v_full_name, NEW.email, v_role, 0, 1)
    ON CONFLICT (id) DO NOTHING;

    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS on_auth_user_created ON auth.users;
CREATE TRIGGER on_auth_user_created
    AFTER INSERT ON auth.users
    FOR EACH ROW EXECUTE FUNCTION public.handle_new_user();

-- ----------------------------------------------------------------------------
-- 2. CLASSES & CLASS MEMBERS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.classes (
    id BIGSERIAL PRIMARY KEY,
    name TEXT NOT NULL,
    grade_level SMALLINT NOT NULL CHECK (grade_level BETWEEN 10 AND 12),
    major TEXT NOT NULL,
    academic_year TEXT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (name, academic_year)
);

CREATE TABLE IF NOT EXISTS public.class_members (
    id BIGSERIAL PRIMARY KEY,
    class_id BIGINT NOT NULL REFERENCES public.classes(id) ON DELETE CASCADE,
    user_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    role TEXT NOT NULL DEFAULT 'siswa' CHECK (role IN ('siswa', 'wali_kelas', 'ketua_kelas')),
    joined_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (class_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_cm_user_role ON public.class_members(user_id, role);

-- ----------------------------------------------------------------------------
-- 3. SUBJECTS, MATERIALS, ASSIGNMENTS & SUBMISSIONS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.subjects (
    id BIGSERIAL PRIMARY KEY,
    name TEXT NOT NULL,
    code TEXT NOT NULL UNIQUE,
    class_id BIGINT NOT NULL REFERENCES public.classes(id) ON DELETE CASCADE,
    teacher_id UUID REFERENCES public.profiles(id) ON DELETE SET NULL,
    color TEXT NOT NULL DEFAULT '#6366f1',
    icon TEXT NOT NULL DEFAULT 'book-open',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_subjects_class ON public.subjects(class_id);
CREATE INDEX IF NOT EXISTS idx_subjects_teacher ON public.subjects(teacher_id);

CREATE TABLE IF NOT EXISTS public.materials (
    id BIGSERIAL PRIMARY KEY,
    subject_id BIGINT NOT NULL REFERENCES public.subjects(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    description TEXT,
    content TEXT,
    file_path TEXT,
    video_url TEXT,
    views_count INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_materials_subject_created ON public.materials(subject_id, created_at DESC);

CREATE TABLE IF NOT EXISTS public.assignments (
    id BIGSERIAL PRIMARY KEY,
    subject_id BIGINT NOT NULL REFERENCES public.subjects(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    description TEXT NOT NULL,
    due_date TIMESTAMPTZ NOT NULL,
    max_score NUMERIC(5,2) NOT NULL DEFAULT 100.00,
    attachment TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_assignments_subject_due ON public.assignments(subject_id, due_date);

CREATE TABLE IF NOT EXISTS public.submissions (
    id BIGSERIAL PRIMARY KEY,
    assignment_id BIGINT NOT NULL REFERENCES public.assignments(id) ON DELETE CASCADE,
    student_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    file_path TEXT,
    notes TEXT,
    score NUMERIC(5,2),
    feedback TEXT,
    submitted_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    graded_at TIMESTAMPTZ,
    UNIQUE (assignment_id, student_id)
);

CREATE INDEX IF NOT EXISTS idx_submissions_student ON public.submissions(student_id);

-- ----------------------------------------------------------------------------
-- 4. QUIZZES, QUESTIONS & ATTEMPTS (CBT)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.quizzes (
    id BIGSERIAL PRIMARY KEY,
    subject_id BIGINT NOT NULL REFERENCES public.subjects(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    duration_minutes INTEGER NOT NULL DEFAULT 45,
    passing_score NUMERIC(5,2) NOT NULL DEFAULT 75.00,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_quizzes_subject_active ON public.quizzes(subject_id, is_active);

CREATE TABLE IF NOT EXISTS public.quiz_questions (
    id BIGSERIAL PRIMARY KEY,
    quiz_id BIGINT NOT NULL REFERENCES public.quizzes(id) ON DELETE CASCADE,
    question_text TEXT NOT NULL,
    option_a TEXT NOT NULL,
    option_b TEXT NOT NULL,
    option_c TEXT NOT NULL,
    option_d TEXT NOT NULL,
    correct_option TEXT NOT NULL CHECK (correct_option IN ('A', 'B', 'C', 'D')),
    points NUMERIC(5,2) NOT NULL DEFAULT 10.00
);

CREATE INDEX IF NOT EXISTS idx_qq_quiz ON public.quiz_questions(quiz_id);

CREATE TABLE IF NOT EXISTS public.quiz_attempts (
    id BIGSERIAL PRIMARY KEY,
    quiz_id BIGINT NOT NULL REFERENCES public.quizzes(id) ON DELETE CASCADE,
    student_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    score NUMERIC(6,2) NOT NULL DEFAULT 0.00,
    total_correct INTEGER NOT NULL DEFAULT 0,
    started_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    finished_at TIMESTAMPTZ
);

CREATE INDEX IF NOT EXISTS idx_qa_quiz_student ON public.quiz_attempts(quiz_id, student_id);

-- ----------------------------------------------------------------------------
-- 5. ATTENDANCE, PKL ENTRIES & PORTFOLIOS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.attendance (
    id BIGSERIAL PRIMARY KEY,
    subject_id BIGINT REFERENCES public.subjects(id) ON DELETE SET NULL,
    class_id BIGINT NOT NULL REFERENCES public.classes(id) ON DELETE CASCADE,
    student_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    date DATE NOT NULL DEFAULT CURRENT_DATE,
    status TEXT NOT NULL DEFAULT 'hadir' CHECK (status IN ('hadir', 'izin', 'sakit', 'alpha')),
    notes TEXT
);

CREATE INDEX IF NOT EXISTS idx_att_class_date ON public.attendance(class_id, date);
CREATE INDEX IF NOT EXISTS idx_att_student_date ON public.attendance(student_id, date);

CREATE TABLE IF NOT EXISTS public.pkl_entries (
    id BIGSERIAL PRIMARY KEY,
    student_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    company_name TEXT NOT NULL,
    date DATE NOT NULL DEFAULT CURRENT_DATE,
    activity_description TEXT NOT NULL,
    photo_proof TEXT,
    mentor_notes TEXT,
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_pkl_student_date ON public.pkl_entries(student_id, date DESC);

CREATE TABLE IF NOT EXISTS public.portfolios (
    id BIGSERIAL PRIMARY KEY,
    student_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    category TEXT NOT NULL,
    description TEXT NOT NULL,
    image_url TEXT,
    demo_link TEXT,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_portfolios_student ON public.portfolios(student_id);

-- ----------------------------------------------------------------------------
-- 6. FORUMS, NESTED REPLIES & LIKES
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.forums (
    id BIGSERIAL PRIMARY KEY,
    subject_id BIGINT REFERENCES public.subjects(id) ON DELETE SET NULL,
    user_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    content TEXT NOT NULL,
    likes_count INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_forums_subject_created ON public.forums(subject_id, created_at DESC);

CREATE TABLE IF NOT EXISTS public.forum_replies (
    id BIGSERIAL PRIMARY KEY,
    forum_id BIGINT NOT NULL REFERENCES public.forums(id) ON DELETE CASCADE,
    parent_id BIGINT REFERENCES public.forum_replies(id) ON DELETE CASCADE,
    user_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    content TEXT NOT NULL,
    likes_count INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_fr_forum_parent ON public.forum_replies(forum_id, parent_id, created_at);

CREATE TABLE IF NOT EXISTS public.forum_likes (
    id BIGSERIAL PRIMARY KEY,
    user_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    target_type TEXT NOT NULL CHECK (target_type IN ('forum', 'reply')),
    target_id BIGINT NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, target_type, target_id)
);

-- ----------------------------------------------------------------------------
-- 7. GAMIFICATION (BADGES & USER BADGES) & SYSTEM SETTINGS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.badges (
    id BIGSERIAL PRIMARY KEY,
    name TEXT NOT NULL UNIQUE,
    description TEXT NOT NULL,
    icon TEXT NOT NULL DEFAULT 'award',
    xp_reward INTEGER NOT NULL DEFAULT 50
);

CREATE TABLE IF NOT EXISTS public.user_badges (
    id BIGSERIAL PRIMARY KEY,
    user_id UUID NOT NULL REFERENCES public.profiles(id) ON DELETE CASCADE,
    badge_id BIGINT NOT NULL REFERENCES public.badges(id) ON DELETE CASCADE,
    earned_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, badge_id)
);

CREATE TABLE IF NOT EXISTS public.system_settings (
    id BIGSERIAL PRIMARY KEY,
    setting_key TEXT NOT NULL UNIQUE,
    setting_value TEXT
);

-- ----------------------------------------------------------------------------
-- 8. RPC ATOMIK (XP LEVELING & ANTI DUPLICATE LIKE)
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.award_user_xp(p_user_id UUID, p_amount INTEGER)
RETURNS TABLE(total_xp INTEGER, new_level INTEGER, old_level INTEGER)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public
AS $$
DECLARE
    v_old_xp INTEGER;
    v_old_lvl INTEGER;
    v_new_xp INTEGER;
    v_new_lvl INTEGER;
BEGIN
    SELECT xp, level INTO v_old_xp, v_old_lvl
    FROM public.profiles
    WHERE id = p_user_id
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Profile tidak ditemukan';
    END IF;

    v_new_xp := v_old_xp + GREATEST(0, p_amount);
    v_new_lvl := FLOOR(SQRT(v_new_xp::DOUBLE PRECISION / 100.0))::INTEGER + 1;

    UPDATE public.profiles
    SET xp = v_new_xp, level = v_new_lvl
    WHERE id = p_user_id;

    RETURN QUERY SELECT v_new_xp, v_new_lvl, v_old_lvl;
END;
$$;

CREATE OR REPLACE FUNCTION public.toggle_forum_like(p_target_type TEXT, p_target_id BIGINT)
RETURNS TABLE(already_liked BOOLEAN, likes_count INTEGER)
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public
AS $$
DECLARE
    v_uid UUID := auth.uid();
    v_inserted INTEGER;
    v_count INTEGER;
BEGIN
    IF v_uid IS NULL THEN
        RAISE EXCEPTION 'Unauthorized';
    END IF;

    INSERT INTO public.forum_likes (user_id, target_type, target_id)
    VALUES (v_uid, p_target_type, p_target_id)
    ON CONFLICT (user_id, target_type, target_id) DO NOTHING;

    GET DIAGNOSTICS v_inserted = ROW_COUNT;

    IF p_target_type = 'forum' THEN
        IF v_inserted > 0 THEN
            UPDATE public.forums SET likes_count = public.forums.likes_count + 1 WHERE id = p_target_id;
        END IF;
        SELECT f.likes_count INTO v_count FROM public.forums f WHERE f.id = p_target_id;
        RETURN QUERY SELECT (v_inserted = 0), COALESCE(v_count, 0);
    ELSIF p_target_type = 'reply' THEN
        IF v_inserted > 0 THEN
            UPDATE public.forum_replies SET likes_count = public.forum_replies.likes_count + 1 WHERE id = p_target_id;
        END IF;
        SELECT r.likes_count INTO v_count FROM public.forum_replies r WHERE r.id = p_target_id;
        RETURN QUERY SELECT (v_inserted = 0), COALESCE(v_count, 0);
    ELSE
        RAISE EXCEPTION 'Target tidak valid';
    END IF;
END;
$$;

-- ----------------------------------------------------------------------------
-- 9. ROW LEVEL SECURITY (RLS) POLICIES
-- ----------------------------------------------------------------------------
ALTER TABLE public.profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.classes ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.class_members ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.subjects ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.materials ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.assignments ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.submissions ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.quizzes ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.quiz_questions ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.quiz_attempts ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.attendance ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.pkl_entries ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.portfolios ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.forums ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.forum_replies ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.forum_likes ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.badges ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.user_badges ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.system_settings ENABLE ROW LEVEL SECURITY;

-- Profiles
CREATE POLICY "profiles_select_authenticated" ON public.profiles
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "profiles_update_own" ON public.profiles
    FOR UPDATE TO authenticated USING (auth.uid() = id OR public.current_user_role() = 'admin');

-- Classes & Members
CREATE POLICY "classes_select_all" ON public.classes
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "classes_manage_staff" ON public.classes
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "cm_select_all" ON public.class_members
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "cm_manage_staff" ON public.class_members
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'wali_kelas'));

-- Subjects, Materials, Assignments
CREATE POLICY "subjects_select_all" ON public.subjects
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "subjects_manage_staff" ON public.subjects
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "materials_select_all" ON public.materials
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "materials_manage_staff" ON public.materials
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "assignments_select_all" ON public.assignments
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "assignments_manage_staff" ON public.assignments
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

-- Submissions
CREATE POLICY "submissions_select_own_or_staff" ON public.submissions
    FOR SELECT TO authenticated USING (student_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));
CREATE POLICY "submissions_insert_own" ON public.submissions
    FOR INSERT TO authenticated WITH CHECK (student_id = auth.uid());
CREATE POLICY "submissions_update_own_or_staff" ON public.submissions
    FOR UPDATE TO authenticated USING (student_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

-- Quizzes, Questions & Attempts
CREATE POLICY "quizzes_select_all" ON public.quizzes
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "quizzes_manage_staff" ON public.quizzes
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "qq_select_staff_or_active" ON public.quiz_questions
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "qq_manage_staff" ON public.quiz_questions
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "qa_select_own_or_staff" ON public.quiz_attempts
    FOR SELECT TO authenticated USING (student_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));
CREATE POLICY "qa_insert_own" ON public.quiz_attempts
    FOR INSERT TO authenticated WITH CHECK (student_id = auth.uid());
CREATE POLICY "qa_update_own_or_staff" ON public.quiz_attempts
    FOR UPDATE TO authenticated USING (student_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

-- Attendance, PKL, Portfolios
CREATE POLICY "attendance_select_own_or_staff" ON public.attendance
    FOR SELECT TO authenticated USING (student_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));
CREATE POLICY "attendance_manage_staff" ON public.attendance
    FOR ALL TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'))
    WITH CHECK (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "pkl_select_own_or_staff" ON public.pkl_entries
    FOR SELECT TO authenticated USING (student_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));
CREATE POLICY "pkl_insert_own" ON public.pkl_entries
    FOR INSERT TO authenticated WITH CHECK (student_id = auth.uid());
CREATE POLICY "pkl_update_staff" ON public.pkl_entries
    FOR UPDATE TO authenticated USING (public.current_user_role() IN ('admin', 'guru', 'wali_kelas'));

CREATE POLICY "portfolios_select_all" ON public.portfolios
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "portfolios_manage_own" ON public.portfolios
    FOR ALL TO authenticated USING (student_id = auth.uid() OR public.current_user_role() = 'admin')
    WITH CHECK (student_id = auth.uid() OR public.current_user_role() = 'admin');

-- Forums, Replies & Likes
CREATE POLICY "forums_select_all" ON public.forums
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "forums_insert_own" ON public.forums
    FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());
CREATE POLICY "forums_update_delete_own_or_admin" ON public.forums
    FOR ALL TO authenticated USING (user_id = auth.uid() OR public.current_user_role() = 'admin');

CREATE POLICY "replies_select_all" ON public.forum_replies
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "replies_insert_own" ON public.forum_replies
    FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());
CREATE POLICY "replies_update_delete_own_or_admin" ON public.forum_replies
    FOR ALL TO authenticated USING (user_id = auth.uid() OR public.current_user_role() = 'admin');

CREATE POLICY "fl_select_own" ON public.forum_likes
    FOR SELECT TO authenticated USING (user_id = auth.uid());
CREATE POLICY "fl_insert_own" ON public.forum_likes
    FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid());

-- Badges & Settings
CREATE POLICY "badges_select_all" ON public.badges
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "badges_manage_admin" ON public.badges
    FOR ALL TO authenticated USING (public.current_user_role() = 'admin');

CREATE POLICY "ub_select_all" ON public.user_badges
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "ub_insert_own" ON public.user_badges
    FOR INSERT TO authenticated WITH CHECK (user_id = auth.uid() OR public.current_user_role() IN ('admin', 'guru'));

CREATE POLICY "settings_select_all" ON public.system_settings
    FOR SELECT TO authenticated USING (TRUE);
CREATE POLICY "settings_manage_admin" ON public.system_settings
    FOR ALL TO authenticated USING (public.current_user_role() = 'admin');

-- ----------------------------------------------------------------------------
-- 10. DATA SEEDER AWAL (SIAP PAKAI SETELAH IMPORT)
-- ----------------------------------------------------------------------------
INSERT INTO public.classes (name, grade_level, major, academic_year) VALUES
('XII RPL 1', 12, 'RPL', '2026/2027')
ON CONFLICT (name, academic_year) DO NOTHING;

INSERT INTO public.subjects (name, code, class_id, color, icon)
SELECT 'Matematika Terapan & Logika', 'MTK-XII-RPL1', c.id, '#6366f1', 'calculator'
FROM public.classes c WHERE c.name = 'XII RPL 1' LIMIT 1
ON CONFLICT (code) DO NOTHING;

INSERT INTO public.subjects (name, code, class_id, color, icon)
SELECT 'Pemrograman Web & Basis Data', 'PWB-XII-RPL1', c.id, '#0ea5e9', 'code'
FROM public.classes c WHERE c.name = 'XII RPL 1' LIMIT 1
ON CONFLICT (code) DO NOTHING;

INSERT INTO public.materials (subject_id, title, description, content, views_count)
SELECT s.id, 'Matriks & Transformasi Geometri 2D', 'Pengenalan operasi matriks untuk pemodelan grafika komputer.', 'Matriks digunakan secara luas dalam transformasi 2D/3D pada aplikasi web dan game.', 18
FROM public.subjects s WHERE s.code = 'MTK-XII-RPL1'
AND NOT EXISTS (SELECT 1 FROM public.materials m WHERE m.title = 'Matriks & Transformasi Geometri 2D');

INSERT INTO public.materials (subject_id, title, description, content, views_count)
SELECT s.id, 'Arsitektur Modern Next.js & Supabase RLS', 'Membangun aplikasi full-stack aman dengan PostgreSQL Row Level Security.', 'Gunakan RLS policy pada setiap tabel agar data siswa dan guru terlindungi langsung di level database.', 24
FROM public.subjects s WHERE s.code = 'PWB-XII-RPL1'
AND NOT EXISTS (SELECT 1 FROM public.materials m WHERE m.title = 'Arsitektur Modern Next.js & Supabase RLS');

INSERT INTO public.assignments (subject_id, title, description, due_date, max_score)
SELECT s.id, 'Implementasi CRUD LMS dengan Supabase', 'Buat halaman daftar materi dan pengumpulan tugas menggunakan Next.js App Router & Supabase.', NOW() + INTERVAL '7 days', 100.00
FROM public.subjects s WHERE s.code = 'PWB-XII-RPL1'
AND NOT EXISTS (SELECT 1 FROM public.assignments a WHERE a.title = 'Implementasi CRUD LMS dengan Supabase');

INSERT INTO public.quizzes (subject_id, title, duration_minutes, passing_score, is_active)
SELECT s.id, 'Kuis Logika & Matriks Dasar', 30, 75.00, TRUE
FROM public.subjects s WHERE s.code = 'MTK-XII-RPL1'
AND NOT EXISTS (SELECT 1 FROM public.quizzes q WHERE q.title = 'Kuis Logika & Matriks Dasar');

INSERT INTO public.quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, points)
SELECT q.id, 'Jika matriks A berordo 2x3 dan matriks B berordo 3x2, maka hasil perkalian A x B berordo...', '2x2', '3x3', '2x3', '3x2', 'A', 50.00
FROM public.quizzes q WHERE q.title = 'Kuis Logika & Matriks Dasar'
AND NOT EXISTS (SELECT 1 FROM public.quiz_questions qq WHERE qq.quiz_id = q.id AND qq.question_text LIKE 'Jika matriks A%');

INSERT INTO public.quiz_questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, points)
SELECT q.id, 'Pada PostgreSQL di Supabase, fitur keamanan untuk membatasi akses baris per pengguna adalah...', 'CORS Header', 'Row Level Security (RLS)', 'CSS Variables', 'LocalStorage', 'B', 50.00
FROM public.quizzes q WHERE q.title = 'Kuis Logika & Matriks Dasar'
AND NOT EXISTS (SELECT 1 FROM public.quiz_questions qq WHERE qq.quiz_id = q.id AND qq.question_text LIKE 'Pada PostgreSQL%');

INSERT INTO public.badges (name, description, icon, xp_reward) VALUES
('First Step', 'Menyelesaikan tugas pertama di MathTIK Edu LMS.', 'footprints', 50),
('Quiz Master', 'Mendapatkan nilai 100 pada kuis CBT.', 'crown', 150),
('Forum Guru', 'Membuat lebih dari 5 postingan diskusi yang bermanfaat.', 'message-square', 100),
('PKL Champion', 'Menyelesaikan 30 hari jurnal magang PKL yang disetujui.', 'trophy', 300)
ON CONFLICT (name) DO UPDATE SET description = EXCLUDED.description, xp_reward = EXCLUDED.xp_reward;

INSERT INTO public.system_settings (setting_key, setting_value) VALUES
('school_name', 'SMK/SMA Unggulan MathTIK'),
('school_tagline', 'Belajar Matematika & Teknologi Lebih Interaktif'),
('active_academic_year', '2026/2027')
ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value;
