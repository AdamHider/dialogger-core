<?php

namespace App\Services;

class DialogService
{

    private $totalConnections = 3;
    private array $staticSymbols = ['.', '...', '!', '?', ',', ':', ';', '—', '-'];

    public function process(string $json): array
    {
        $items = json_decode($json, true);
        if (!is_array($items)) return [];

        foreach ($items as &$item) {
            if (isset($item['markup'])) {
                $rawTokens = $this->parseMarkup($item['markup']);
                $item['expected_text'] = $this->buildExpectedText($rawTokens);
                $item['tokens'] = $this->prepareClientTokens($rawTokens);
                unset($item['markup']);
            }
        }
        return $items;
    }

    private function prepareClientTokens(array $tokens): array
    {
        $count = count($tokens);
        
        // 1. Создаем "Золотую цепь" (массив стыков)
        $chain = [0]; 
        for ($i = 1; $i < $count; $i++) {
            $chain[] = rand(1, $this->totalConnections);
        }
        $chain[] = 0; 

        $clientTokens = [];
        foreach ($tokens as $i => $token) {
            $id = $i + 1;
            $pLeft  = $chain[$i];
            $pRight = $chain[$i + 1];

            $base = ['id' => $id, 'type' => $token['type']];

            // --- TRANSFORMER ---
            if ($token['type'] === 'transformer') {
                $connCycle = [];
                foreach ($token['forms'] as $f) {
                    if ($f === $token['correct_text']) {
                        $connCycle[] = [$pLeft, $pRight];
                    } else {
                        $connCycle[] = $this->generateWrongConn($pLeft, $pRight);
                    }
                }
                $initialIdx = array_search($token['initial_text'], $token['forms']) ?: 0;

                $clientTokens[] = array_merge($base, [
                    'text' => $token['initial_text'],
                    'forms' => $token['forms'],
                    'connCycle' => $connCycle,
                    'leftConn' => $connCycle[$initialIdx][0],
                    'rightConn' => $connCycle[$initialIdx][1]
                ]);
            } 
            // --- MIRROR ---
            elseif ($token['type'] === 'mirror') {
                // Генерируем связи для обоих состояний
                // Начальные связи зависят от initial_text
                $currentIsOriginal = ($token['initial_text'] === $token['original']);

                $clientTokens[] = array_merge($base, [
                    'text' => $token['initial_text'],
                    'original' => $token['original'],
                    'opposite' => $token['opposite'],
                    'leftConn' => $currentIsOriginal ? $pLeft : $pRight,
                    'rightConn' => $currentIsOriginal ? $pRight : $pLeft
                ]);
            }
            // --- STANDARD / MYSTERY / STATIC ---
            else {
                $isStatic = in_array($token['text'], $this->staticSymbols);
                $clientTokens[] = array_merge($base, [
                    'text' => $token['text'],
                    'type' => $isStatic ? 'static' : $token['type'],
                    'static' => $isStatic,
                    'hidden' => ($token['type'] === 'mystery'),
                    'leftConn' => $pLeft,
                    'rightConn' => $pRight
                ]);
            }
        }
        return $clientTokens;
    }

    private function generateWrongConn($pLeft, $pRight): array
    {
        do {
            $rL = rand(1, $this->totalConnections);
            $rR = rand(1, $this->totalConnections);
        } while ($rL === $pLeft && $rR === $pRight);
        return [$rL, $rR];
    }

    private function handleSpecialToken(string $content): array
    {
        $prefix = substr($content, 0, 1);
        $body = substr($content, 1);

        if ($prefix === '?') {
            return ['text' => $body, 'correct_text' => $body, 'type' => 'mystery'];
        }

        if ($prefix === '+') {
            $delimiter = (strpos($body, '/') !== false) ? '/' : ',';
            $rawParts = explode($delimiter, $body);
            
            $correctValue = '';
            $cleanParts = [];
            foreach ($rawParts as $p) {
                $clean = ltrim($p, '+');
                if (strpos($p, '+') === 0) $correctValue = $clean;
                $cleanParts[] = $clean;
            }

            if (!$correctValue) $correctValue = $cleanParts[0];
            $wrongValues = array_values(array_filter($cleanParts, fn($p) => $p !== $correctValue));

            return [
                'type' => ($delimiter === '/') ? 'mirror' : 'transformer',
                'correct_text' => $correctValue,
                'initial_text' => !empty($wrongValues) ? $wrongValues[0] : $correctValue,
                'forms' => $cleanParts,
                'original' => $cleanParts[0] ?? null,
                'opposite' => $cleanParts[1] ?? null
            ];
        }
        return ['text' => $content, 'type' => 'standard'];
    }

    private function parseMarkup(string $markup): array
    {
        $tokens = [];
        $pattern = '/\[([^\]]+)\]|\.{3}|[.,!?;:—\-]|[\p{L}\d\']+/u';
        preg_match_all($pattern, $markup, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $value = $match[0];
            if (strpos($value, '[') === 0) {
                $tokens[] = $this->handleSpecialToken($match[1]);
            } else {
                $tokens[] = ['text' => $value, 'type' => 'standard'];
            }
        }
        return $tokens;
    }

    private function buildExpectedText(array $tokens): string
    {
        $words = array_map(fn($t) => $t['correct_text'] ?? $t['text'], $tokens);
        return preg_replace('/\s([.,!?;:—])/', '$1', implode(' ', $words));
    }
}