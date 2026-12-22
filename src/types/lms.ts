export type UserRole = 'admin' | 'guru' | 'wali_kelas' | 'siswa';

export interface Profile {
  id: string;
  username: string;
  full_name: string;
  email: string;
  role: UserRole;
  avatar_url: string | null;
  bio: string | null;
  xp: number;
  level: number;
  created_at: string;
}

export interface ClassRoom {
  id: number;
  name: string;
  grade_level: number;
  major: string;
  academic_year: string;
}

export interface Subject {
  id: number;
  name: string;
  code: string;
  class_id: number;
  teacher_id: string | null;
  color: string;
  icon: string;
}

export interface QuizQuestionPublic {
  id: number;
  quiz_id: number;
  question_text: string;
  option_a: string;
  option_b: string;
  option_c: string;
  option_d: string;
  points: number;
}

export interface ForumReplyNode {
  id: number;
  forum_id: number;
  parent_id: number | null;
  user_id: string;
  content: string;
  likes_count: number;
  created_at: string;
  author_name: string;
  author_role: UserRole;
  is_liked: boolean;
  children: ForumReplyNode[];
}
