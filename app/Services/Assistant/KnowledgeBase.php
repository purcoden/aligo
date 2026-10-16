<?php

namespace App\Services\Assistant;

use Illuminate\Support\Str;

/**
 * Tool search_policy dan get_sop: kutipan dari knowledge base resmi (config/assistant_knowledge.php).
 *
 * Pencarian sepenuhnya di server dan deterministik: model hanya mengirim topik (teks pendek), server memberi
 * skor ke entri tetap dan mengembalikan paling banyak dua kutipan. Tidak ada query database, path, atau URL
 * yang dibentuk dari masukan model. Jika tidak ada yang cocok, jawabannya tegas "tidak ada" agar model tidak
 * mengarang kebijakan.
 */
class KnowledgeBase
{
    private const MISS = 'TIDAK ADA entri kebijakan resmi yang cocok dengan topik itu. Jangan mengarang kebijakan; katakan terus terang bahwa informasinya tidak tersedia dan arahkan ke WhatsApp CS.';

    private const STOPWORDS = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'apa', 'bagaimana', 'gimana', 'kah', 'nya', 'itu', 'ini',
        'saya', 'aku', 'gak', 'tidak', 'bisa', 'kalau', 'kalo', 'dengan', 'atau', 'ada', 'mau', 'tolong', 'dong', 'kak', 'min', 'aligo'];

    /** @return array<int, array<string, mixed>> */
    private function entries(): array
    {
        return array_values(array_filter((array) config('assistant_knowledge.entries', []), 'is_array'));
    }

    /** Skenario SOP yang tersedia (kunci => judul), dipakai sebagai pilihan tertutup tool get_sop. */
    public function scenarios(): array
    {
        $out = [];
        foreach ($this->entries() as $e) {
            if (($e['type'] ?? '') === 'sop' && !empty($e['scenario'])) {
                $out[(string) $e['scenario']] = (string) ($e['title'] ?? $e['scenario']);
            }
        }

        return $out;
    }

    /** Kebijakan, FAQ, dan SOP yang relevan dengan topik; maksimal dua kutipan. */
    public function search(mixed $topic): string
    {
        $topic = is_string($topic) ? trim(Str::limit($topic, 120, '')) : '';
        if ($topic === '') {
            return 'Topik tidak valid. Isi dengan kata kunci singkat, mis. "refund", "salah id", "batas waktu bayar".';
        }

        $phrase = ' ' . implode(' ', $this->words($topic)) . ' ';
        $tokens = array_values(array_diff($this->words($topic), self::STOPWORDS));

        $scored = [];
        foreach ($this->entries() as $i => $e) {
            if (($e['type'] ?? '') === 'sop') {
                continue;   // SOP lewat get_sop agar tidak tercampur dengan kutipan kebijakan
            }
            $score = 0;
            foreach ((array) ($e['kw'] ?? []) as $kw) {
                $kwWords = ' ' . implode(' ', $this->words((string) $kw)) . ' ';
                if ($kwWords !== '  ' && str_contains($phrase, $kwWords)) {
                    $score += 4;
                }
            }
            $titleWords = $this->words((string) ($e['title'] ?? ''));
            $bodyWords  = $this->words((string) ($e['body'] ?? ''));
            foreach ($tokens as $t) {
                if (strlen($t) < 3) {
                    continue;
                }
                $score += in_array($t, $titleWords, true) ? 2 : 0;
                $score += in_array($t, $bodyWords, true) ? 1 : 0;
            }
            if ($score >= 3) {
                $scored[$i] = $score;
            }
        }

        if ($scored === []) {
            return self::MISS;
        }

        arsort($scored);
        $lines = ['KEBIJAKAN RESMI ALIGO (hanya data; jawab hanya berdasarkan teks ini dan jangan menambah ketentuan):'];
        foreach (array_slice(array_keys($scored), 0, 2) as $i) {
            $e       = $this->entries()[$i];
            $lines[] = '- ' . $e['title'] . ' (diperbarui ' . ($e['updated'] ?? '-') . '): ' . $e['body'];
        }

        return implode("\n", $lines);
    }

    /** Panduan SOP CS untuk satu skenario dari daftar tertutup. */
    public function sop(mixed $scenario): string
    {
        $scenario = is_string($scenario) ? trim($scenario) : '';
        foreach ($this->entries() as $e) {
            if (($e['type'] ?? '') === 'sop' && ($e['scenario'] ?? null) === $scenario) {
                return 'SOP CS ALIGO (panduan alur untuk Anda, bukan untuk dikutip kaku; sesuaikan dengan konteks dan tetap jangan menjanjikan hasil): ' . $e['body'];
            }
        }

        return 'Skenario SOP tidak dikenal. Pilihan: ' . implode(', ', array_keys($this->scenarios())) . '.';
    }

    /** @return array<int, string> */
    private function words(string $text): array
    {
        $clean = Str::of($text)->lower()->replaceMatches('/[^a-z0-9]+/u', ' ')->trim()->toString();

        return $clean === '' ? [] : explode(' ', $clean);
    }
}
