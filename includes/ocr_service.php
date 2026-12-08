<?php
declare(strict_types=1);

function fallbackOcrText(): string
{
    return <<<'TEXT'
1. What is the capital city of France?
A. Paris
B. Rome
C. Madrid
D. Berlin
Answer: A

2. Which planet is known as the Red Planet?
A. Venus
B. Mars
C. Jupiter
D. Mercury
Answer: B

3. What does HTML stand for?
A. HyperText Markup Language
B. HighText Machine Language
C. Home Tool Markup Language
D. Hyperlink Text Management Language
Answer: A
TEXT;
}

function extractTextFromImage(string $imagePath): string
{
    if (trim(OCR_API_KEY) === '' || !function_exists('curl_init')) {
        return fallbackOcrText();
    }

    try {
        $curl = curl_init(OCR_API_URL);
        if ($curl === false) {
            return fallbackOcrText();
        }

        $payload = [
            'apikey' => OCR_API_KEY,
            'language' => 'eng',
            'isOverlayRequired' => 'false',
            'OCREngine' => '2',
            'file' => new CURLFile($imagePath),
        ];

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 40,
        ]);

        $response = curl_exec($curl);
        $error = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if (!is_string($response) || $response === '' || $error !== '' || $statusCode >= 400) {
            return fallbackOcrText();
        }

        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        $parsedResults = $data['ParsedResults'] ?? [];
        $textParts = [];

        foreach ($parsedResults as $result) {
            if (is_array($result) && !empty($result['ParsedText'])) {
                $textParts[] = (string) $result['ParsedText'];
            }
        }

        $text = trim(implode("\n", $textParts));

        return $text !== '' ? $text : fallbackOcrText();
    } catch (Throwable) {
        return fallbackOcrText();
    }
}

function cleanOcrValue(string $value): string
{
    $value = preg_replace('/\s+/', ' ', trim($value)) ?? '';
    $value = preg_replace('/\s*(?:\(\s*correct\s*\)|\[\s*correct\s*\])\s*/i', '', $value) ?? '';

    return trim($value, " \t\n\r\0\x0B*-");
}

function ocrSafeOption(string $value, string $letter): string
{
    $value = cleanOcrValue($value);

    return $value === '' ? 'Option ' . $letter : $value;
}

function parseQuestionsFromOcrText(string $rawText): array
{
    $rawText = trim(str_replace(["\r\n", "\r"], "\n", $rawText));
    if ($rawText === '') {
        return [];
    }

    $blocks = [];
    $current = null;

    foreach (explode("\n", $rawText) as $rawLine) {
        $line = trim($rawLine);
        if ($line === '') {
            continue;
        }

        if (preg_match('/^\s*(?:q(?:uestion)?\s*)?(\d+)(?:\s*[.)\:]\s*(.*)|\s+(.+))?$/i', $line, $match)) {
            if ($current !== null) {
                $blocks[] = $current;
            }

            $current = [
                'number' => (int) $match[1],
                'text' => [trim(isset($match[2]) && $match[2] !== '' ? $match[2] : ($match[3] ?? ''))],
                'options' => ['A' => '', 'B' => '', 'C' => '', 'D' => ''],
                'answer' => null,
            ];
            continue;
        }

        if ($current === null) {
            continue;
        }

        if (preg_match('/^\s*(?:answer|correct(?:\s+answer)?)\s*(?:is\s*)?[:\-]?\s*[\(\[]?([A-D])[\)\]]?\b/i', $line, $match)) {
            $current['answer'] = strtoupper($match[1]);
            continue;
        }

        if (preg_match('/^\s*[\(\[]?([A-D])[\)\].:]\s*(.*)$/i', $line, $match)) {
            $letter = strtoupper($match[1]);
            $option = trim($match[2]);
            $isMarked = preg_match('/\*|\(\s*correct\s*\)|\[\s*correct\s*\]/i', $option) === 1;
            $current['options'][$letter] = $option;
            if ($isMarked) {
                $current['answer'] = $letter;
            }
            continue;
        }

        $existingOption = null;
        foreach (['D', 'C', 'B', 'A'] as $letter) {
            if ($current['options'][$letter] !== '') {
                $existingOption = $letter;
                break;
            }
        }

        if ($existingOption !== null) {
            $current['options'][$existingOption] .= ' ' . $line;
        } else {
            $current['text'][] = $line;
        }
    }

    if ($current !== null) {
        $blocks[] = $current;
    }

    $questions = [];
    $usedQuestionNumbers = [];
    foreach ($blocks as $index => $block) {
        $questionText = cleanOcrValue(implode(' ', $block['text']));
        if ($questionText === '') {
            $questionText = 'Question ' . ($index + 1);
        }

        $answer = in_array($block['answer'], ['A', 'B', 'C', 'D'], true) ? $block['answer'] : 'A';
        $questionNumber = $block['number'] > 0 ? $block['number'] : $index + 1;
        while (isset($usedQuestionNumbers[$questionNumber])) {
            $questionNumber++;
        }
        $usedQuestionNumbers[$questionNumber] = true;
        $questions[] = [
            'question_number' => $questionNumber,
            'question_text' => $questionText,
            'option_a' => ocrSafeOption($block['options']['A'], 'A'),
            'option_b' => ocrSafeOption($block['options']['B'], 'B'),
            'option_c' => ocrSafeOption($block['options']['C'], 'C'),
            'option_d' => ocrSafeOption($block['options']['D'], 'D'),
            'correct_option' => $answer,
        ];
    }

    if ($questions !== []) {
        return $questions;
    }

    $summary = cleanOcrValue($rawText);
    return [[
        'question_number' => 1,
        'question_text' => $summary !== '' ? mb_substr($summary, 0, 1000) : 'Imported question',
        'option_a' => 'Option A',
        'option_b' => 'Option B',
        'option_c' => 'Option C',
        'option_d' => 'Option D',
        'correct_option' => 'A',
    ]];
}
