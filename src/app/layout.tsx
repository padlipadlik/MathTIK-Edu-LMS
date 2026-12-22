import type { Metadata } from 'next';
import { Plus_Jakarta_Sans } from 'next/font/google';
import './globals.css';
import { ThemeProvider } from '@/components/ThemeProvider';

const jakarta = Plus_Jakarta_Sans({
  subsets: ['latin'],
  variable: '--font-jakarta',
  weight: ['400', '500', '600', '700', '800'],
});

export const metadata: Metadata = {
  title: 'MathTIK Edu LMS',
  description: 'Learning Management System Modern SMA/SMK berbasis Next.js & Supabase',
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="id" data-theme="light" className={jakarta.variable}>
      <body className="font-sans antialiased min-h-screen pb-24 lg:pb-8">
        <ThemeProvider>{children}</ThemeProvider>
      </body>
    </html>
  );
}
