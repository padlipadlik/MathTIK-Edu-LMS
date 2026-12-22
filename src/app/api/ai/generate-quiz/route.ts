import { NextResponse } from 'next/server';
import { createClient } from '@/lib/supabase/server';

export async function POST(request: Request) {
  const supabase = createClient();
  const {
    data: { user },
  } = await supabase.auth.getUser();

  if (!user) {
    return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
  }

  const { data: profile } = await supabase.from('profiles').select('role').eq('id', user.id).single();
  if (!profile || !['admin', 'guru', 'wali_kelas'].includes(profile.role)) {
    return NextResponse.json({ error: 'Hanya Guru/Admin yang dapat menggunakan Quiz Generator.' }, { status: 403 });
  }

  const body = await request.json().catch(() => ({}));
  const subjectName = String(body.subjectName ?? 'Pemrograman Web').trim();
  const topic = String(body.topic ?? '').trim();
  const count = Math.max(1, Math.min(10, Number(body.count ?? 5)));

  if (!topic) {
    return NextResponse.json({ error: 'Topik soal wajib diisi.' }, { status: 422 });
  }

  const apiKey = process.env.AI_API_KEY?.trim() ?? '';
  const provider = (process.env.AI_PROVIDER ?? 'gemini').toLowerCase();
  const model = process.env.AI_MODEL ?? 'gemini-2.5-flash';

  if (apiKey && provider === 'gemini') {
    try {
      const prompt = `Buat ${count} soal pilihan ganda mapel "${subjectName}" topik "${topic}" dalam JSON array dengan key: question_text, option_a, option_b, option_c, option_d, correct_option (A/B/C/D), explanation, points (10).`;
      const res = await fetch(
        `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent?key=${encodeURIComponent(apiKey)}`,
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            contents: [{ role: 'user', parts: [{ text: prompt }] }],
            generationConfig: { responseMimeType: 'application/json' },
          }),
        }
      );
      if (res.ok) {
        const json = await res.json();
        const raw = json?.candidates?.[0]?.content?.parts?.[0]?.text;
        const parsed = raw ? JSON.parse(raw) : null;
        if (Array.isArray(parsed) && parsed.length > 0) {
          return NextResponse.json({ questions: parsed.slice(0, count), source: 'gemini' });
        }
      }
    } catch {
      // fallback
    }
  }

  // Fallback contextual generator
  const questions = Array.from({ length: count }, (_, idx) => {
    if (idx === 0 && topic.toLowerCase().includes('api')) {
      return {
        question_text: `Pada ${topic}, metode HTTP yang tepat untuk mengambil data resource tanpa mengubah state server adalah...`,
        option_a: 'POST',
        option_b: 'GET',
        option_c: 'DELETE',
        option_d: 'PATCH',
        correct_option: 'B',
        explanation: 'GET bersifat safe dan idempotent untuk membaca data.',
        points: 10,
      };
    }
    return {
      question_text: `[${subjectName}] Soal #${idx + 1} tentang ${topic}: Manakah praktik rekayasa perangkat lunak terbaik yang tepat?`,
      option_a: `Mengabaikan validasi input pada ${topic}`,
      option_b: `Menerapkan standar keamanan, modularitas, dan pengujian pada ${topic}`,
      option_c: `Menyimpan kredensial secara plaintext pada kode ${topic}`,
      option_d: `Menonaktifkan kontrol akses saat menerapkan ${topic}`,
      correct_option: 'B',
      explanation: `Standar keamanan, modularitas, dan pengujian wajib diterapkan pada ${topic}.`,
      points: 10,
    };
  });

  return NextResponse.json({ questions, source: 'edubot-smart-fallback' });
}
