import { NextResponse } from 'next/server';
import { createClient } from '@/lib/supabase/server';

function calculateIpv4Subnet(ip: string, cidr: number): string {
  const parts = ip.split('.').map(Number);
  if (parts.length !== 4 || parts.some((n) => Number.isNaN(n) || n < 0 || n > 255)) {
    return '';
  }
  const ipNum = (((parts[0] << 24) | (parts[1] << 16) | (parts[2] << 8) | parts[3]) >>> 0);
  const mask = cidr === 0 ? 0 : ((~0 << (32 - cidr)) >>> 0);
  const net = (ipNum & mask) >>> 0;
  const bcast = (net | (~mask >>> 0)) >>> 0;
  const toIp = (n: number) => [(n >>> 24) & 255, (n >>> 16) & 255, (n >>> 8) & 255, n & 255].join('.');
  const total = Math.pow(2, 32 - cidr);
  const usable = cidr >= 31 ? 0 : total - 2;

  return [
    `Berikut hasil perhitungan **Subnetting IPv4** untuk \`${ip}/${cidr}\`:\n`,
    '```text',
    `IP Input          : ${ip}/${cidr}`,
    `Subnet Mask       : ${toIp(mask)}`,
    `Network Address   : ${toIp(net)}`,
    `Broadcast Address : ${toIp(bcast)}`,
    `Range Host Valid  : ${cidr >= 31 ? '-' : `${toIp(net + 1)} - ${toIp(bcast - 1)}`}`,
    `Jumlah Host Valid : ${usable} host (dari ${total} total IP)`,
    '```',
  ].join('\n');
}

function smartVocationalFallback(prompt: string, topic: string): string {
  const cidrMatch = prompt.match(/(\d{1,3}(?:\.\d{1,3}){3})\s*\/\s*(\d{1,2})/);
  if (cidrMatch) {
    const cidr = Number(cidrMatch[2]);
    if (cidr >= 8 && cidr <= 30) {
      const calc = calculateIpv4Subnet(cidrMatch[1], cidr);
      if (calc) return calc;
    }
  }

  const q = `${prompt} ${topic}`.toLowerCase();
  if (q.includes('mikrotik') || q.includes('nat') || q.includes('firewall')) {
    return [
      'Berikut panduan konfigurasi dasar **Mikrotik RouterOS** (NAT Masquerade):\n',
      '```routeros',
      '/ip address add address=192.168.10.1/24 interface=ether2-lan',
      '/ip firewall nat add chain=srcnat out-interface=ether1-wan action=masquerade',
      '/ip dns set servers=8.8.8.8,1.1.1.1 allow-remote-requests=yes',
      '```',
    ].join('\n');
  }

  if (q.includes('supabase') || q.includes('sql') || q.includes('rls')) {
    return [
      'Pada arsitektur **Next.js + Supabase**, query data aman dengan RLS Policy:\n',
      '```typescript',
      "const { data, error } = await supabase",
      "  .from('materials')",
      "  .select('id, title, subjects(code, name)')",
      "  .order('created_at', { ascending: false });",
      '```',
    ].join('\n');
  }

  return [
    `Halo! Saya **EduBot** (Topik: **${topic}**). Berikut pola kode **TypeScript / Next.js** yang bersih untuk dipelajari:\n`,
    '```typescript',
    'export async function fetchMateri(endpoint: string) {',
    '  const res = await fetch(endpoint, { headers: { Accept: "application/json" } });',
    '  if (!res.ok) throw new Error(`HTTP ${res.status}`);',
    '  return res.json();',
    '}',
    '```',
    '\nCoba tanyakan konsep SQL, Mikrotik, atau masukkan IP CIDR seperti `192.168.10.0/26`!',
  ].join('\n');
}

export async function POST(request: Request) {
  const supabase = createClient();
  const {
    data: { user },
  } = await supabase.auth.getUser();

  if (!user) {
    return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
  }

  const body = await request.json().catch(() => ({}));
  const prompt = String(body.prompt ?? '').trim();
  const topic = String(body.topic ?? 'Umum Vokasi').trim();

  if (!prompt) {
    return NextResponse.json({ error: 'Pertanyaan tidak boleh kosong.' }, { status: 422 });
  }

  const apiKey = process.env.AI_API_KEY?.trim() ?? '';
  const provider = (process.env.AI_PROVIDER ?? 'gemini').toLowerCase();
  const model = process.env.AI_MODEL ?? 'gemini-2.5-flash';

  if (apiKey) {
    try {
      const sys = `Kamu adalah EduBot mentor vokasi SMK/SMA yang ramah. Topik: ${topic}. Sertakan contoh kode markdown jika relevan.`;
      if (provider === 'gemini') {
        const res = await fetch(
          `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent?key=${encodeURIComponent(apiKey)}`,
          {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              systemInstruction: { parts: [{ text: sys }] },
              contents: [{ role: 'user', parts: [{ text: prompt }] }],
            }),
          }
        );
        if (res.ok) {
          const json = await res.json();
          const text = json?.candidates?.[0]?.content?.parts?.[0]?.text;
          if (text) return NextResponse.json({ reply: text, source: 'gemini' });
        }
      } else {
        const url =
          provider === 'deepseek'
            ? 'https://api.deepseek.com/chat/completions'
            : 'https://api.openai.com/v1/chat/completions';
        const res = await fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${apiKey}` },
          body: JSON.stringify({
            model: model || (provider === 'deepseek' ? 'deepseek-chat' : 'gpt-4o-mini'),
            messages: [
              { role: 'system', content: sys },
              { role: 'user', content: prompt },
            ],
          }),
        });
        if (res.ok) {
          const json = await res.json();
          const text = json?.choices?.[0]?.message?.content;
          if (text) return NextResponse.json({ reply: text, source: provider });
        }
      }
    } catch {
      // Fallback ke Smart Vocational Response
    }
  }

  return NextResponse.json({
    reply: smartVocationalFallback(prompt, topic),
    source: 'edubot-smart-fallback',
  });
}
