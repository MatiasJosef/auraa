<?php
declare(strict_types=1);

/**
 * ИИ для aura•sites: VK-бот (сообщения сообщества) и автоответы в чатах сайта.
 *
 * Провайдеры (все работают из России или не требуют ключа):
 *  - gigachat    — Сбер GigaChat, бесплатный тариф «для физических лиц», работает в РФ без VPN;
 *  - yandexgpt   — YandexGPT Lite (Yandex Cloud), работает в РФ, нужен Api-ключ + folder id;
 *  - openrouter  — OpenRouter, бесплатные модели (:free). С 2026 года ограничения для РФ:
 *                  регистрация часто только через VPN, американские модели недоступны,
 *                  возможен отказ по IP — используйте как запасной, не основной;
 *  - gemini      — Google Gemini (ВАЖНО: из РФ напрямую НЕ работает — нужен зарубежный
 *                  прокси-адрес в поле «Базовый URL», либо хостинг вне РФ);
 *  - pollinations— Pollinations.ai, вообще без ключа, резервный вариант.
 *
 * Режим «auto»: пробуем по очереди всё, что настроено, затем безключевой резерв.
 *
 * Ответы строятся из трёх источников:
 *  1) системный промпт (услуги, цены, тон общения);
 *  2) база знаний «вопрос → мини-ответ» (data/ai-kb.txt или поле в админке) —
 *     бот подбирает подходящие пары и разворачивает мини-ответ в подробный;
 *  3) свежий текст главной страницы сайта (кэш 6 часов) — факты о работах и ценах.
 */

require_once __DIR__ . '/helpers.php';

/* ------------------------- настройки ------------------------- */

function ai_default_prompt(): string
{
    return "Ты — Аура, дружелюбный ИИ-помощник студии aura•sites (сайт https://up.aura-assistant.ru). "
        . "Студия делает небольшие сайты: готовые работы с витрины — от 990 ₽ (меняем тексты, фото и контакты под клиента, ~1 день), "
        . "адаптация готовой основы под бренд — от 1 990 ₽ (1–2 дня), сайт с нуля под идею — от 2 990 ₽ (1–3 дня). "
        . "Без CRM и сложных интеграций: аккуратные небольшие сайты, быстро и недорого. "
        . "Группа ВКонтакте: https://vk.ru/aursites. Файлы сайта клиент забирает навсегда, помогаем с размещением на хостинге. "
        . "Отвечай по-русски, тепло и по делу, коротко (2–5 предложений), без выдуманных фактов и без markdown-разметки. "
        . "Если спрашивают цену — называй «от» и уточняй, какой сайт нужен. Если вопрос сложный (договор, оплата, правки, сроки конкретного заказа) — "
        . "скажи, что мастер ответит лично, и предложи написать «оператор», чтобы позвать человека. Не обещай того, чего нет в описании услуг. "
        . "Не выдумывай состав услуг и детали (количество блоков, SEO, домены и т.п.) — если точных данных нет, скажи, что детали уточнит мастер.";
}

function ai_prompt(): string
{
    $p = trim((string)setting('ai_prompt', ''));
    return $p !== '' ? $p : ai_default_prompt();
}

/** Список провайдеров в порядке попытки. @return string[] */
function ai_provider_order(): array
{
    $all = ['gigachat', 'yandexgpt', 'openrouter', 'gemini', 'pollinations'];
    $sel = (string)setting('ai_provider', 'auto');
    if ($sel !== 'auto' && in_array($sel, $all, true)) {
        $rest = array_values(array_diff($all, [$sel]));
        return array_merge([$sel], $rest); // выбранный — первым, остальные как резерв
    }
    return $all;
}

function ai_provider_ready(string $p): bool
{
    switch ($p) {
        case 'gigachat':   return trim((string)setting('ai_gigachat_key', '')) !== '';
        case 'yandexgpt':  return trim((string)setting('ai_yandex_key', '')) !== '' && trim((string)setting('ai_yandex_folder', '')) !== '';
        case 'openrouter': return trim((string)setting('ai_openrouter_key', '')) !== '';
        case 'gemini':     return trim((string)setting('ai_gemini_key', '')) !== '';
        case 'pollinations': return true; // без ключа
    }
    return false;
}

/* ------------------------- база знаний ------------------------- */

function ai_kb_path(): string
{
    return dirname(__DIR__) . '/data/ai-kb.txt';
}

function ai_kb_default(): string
{
    return "В: Сколько стоит готовый сайт с витрины?\nО: От 990 ₽. Меняем тексты, фото и контакты под вас, примерно 1 день.\n\n"
        . "В: Сколько стоит сайт с нуля?\nО: От 2 990 ₽, сборка 1–3 дня под вашу идею.\n\n"
        . "В: Сколько стоит адаптация готового сайта под мой бренд?\nО: От 1 990 ₽, 1–2 дня: цвета, блоки, структура под вас.\n\n"
        . "В: Что входит в цену?\nО: Вёрстка, ваши тексты и фото, правки по ходу без доплат за каждую запятую. Файлы ваши навсегда.\n\n"
        . "В: Как заказать сайт?\nО: Напишите прямо здесь: что понравилось на витрине или какая идея. Мастер обсудит детали лично.\n\n"
        . "В: Какие сроки?\nО: Готовый сайт ≈1 день, адаптация 1–2 дня, с нуля 1–3 дня.\n\n"
        . "В: Можно посмотреть примеры / демо?\nО: Да, у каждой работы на https://up.aura-assistant.ru есть живое демо — всё можно «пощупать».\n\n"
        . "В: Поможете разместить сайт на хостинге? Домен?\nО: Да, отдаём файлы и помогаем с размещением. Детали по домену уточнит мастер.\n\n"
        . "В: Будут ли правки? Сколько стоят?\nО: Правки по ходу сборки — без доплат. Точные условия по конкретному заказу уточнит мастер.\n\n"
        . "В: Делаете интернет-магазины, CRM, сложные интеграции?\nО: Нет, только аккуратные небольшие сайты без корпоративных монстров — зато быстро и недорого.\n\n"
        . "В: Как оплатить? Есть ли договор?\nО: По оплате и договору мастер ответит лично — напишите «оператор», и я его позову.\n\n"
        . "В: Какие контакты? Где вы находитесь?\nО: Сайт https://up.aura-assistant.ru, группа https://vk.ru/aursites. Работаем онлайн.\n";
}

function ai_kb_get(): string
{
    $f = ai_kb_path();
    if (is_file($f)) {
        $t = trim((string)@file_get_contents($f));
        if ($t !== '') return $t;
    }
    $s = trim((string)setting('ai_kb', ''));
    return $s !== '' ? $s : ai_kb_default();
}

/** Сохраняем и в файл (можно править по FTP), и в настройки (резерв). */
function ai_kb_save(string $text): bool
{
    set_setting('ai_kb', $text);
    $f = ai_kb_path();
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0755, true);
    return @file_put_contents($f, $text) !== false;
}

/** Разбор базы на пары. Формат: «В: вопрос» с новой строки «О: мини-ответ», пары через пустую строку. */
function ai_kb_entries(?string $kb = null): array
{
    $kb = $kb ?? ai_kb_get();
    $out = [];
    foreach (preg_split('/\R\s*\R/u', $kb) ?: [] as $block) {
        $block = trim($block);
        if ($block === '') continue;
        if (preg_match('/^(?:В|Вопрос|Q)\s*:\s*(.+?)\R\s*(?:О|Ответ|A)\s*:\s*(.+)$/isu', $block, $m)) {
            $out[] = ['q' => trim($m[1]), 'a' => trim($m[2])];
        }
    }
    return $out;
}

function ai_words(string $s): array
{
    $s = mb_strtolower(str_replace('ё', 'е', $s), 'UTF-8');
    preg_match_all('/[a-zа-я0-9]{3,}/u', $s, $m);
    return array_values(array_unique($m[0] ?? []));
}

/** Подбираем до 3 релевантных пар по пересечению слов вопроса. */
function ai_kb_relevant(string $question, int $limit = 3): string
{
    $qw = ai_words($question);
    if (!$qw) return '';
    $scored = [];
    foreach (ai_kb_entries() as $i => $entry) {
        $qWords = ai_words($entry['q']);
        $aWords = ai_words($entry['a']);
        $score = 0;
        foreach ($qw as $w) {
            if (in_array($w, $qWords, true)) $score += 2;
            elseif (in_array($w, $aWords, true)) $score += 1;
        }
        if ($score > 0) $scored[] = [$score, $i, $entry];
    }
    usort($scored, fn($x, $y) => $y[0] <=> $x[0] ?: $x[1] <=> $y[1]);
    $parts = [];
    foreach (array_slice($scored, 0, $limit) as $s) {
        $parts[] = 'В: ' . $s[2]['q'] . "\nО: " . $s[2]['a'];
    }
    return implode("\n\n", $parts);
}

/* ------------------------- анализ сайта ------------------------- */

/** Текст главной страницы сайта, кэш 6 часов. Пустая строка, если выключено/недоступно. */
function ai_site_context(bool $force = false): string
{
    if (setting('ai_site_analysis', '1') !== '1') return '';
    $cache = json_decode((string)setting('ai_site_cache', ''), true);
    if (!$force && is_array($cache) && (int)($cache['ts'] ?? 0) > time() - 6 * 3600) {
        return (string)($cache['text'] ?? '');
    }
    $url = rtrim((string)(cfg()['site_url'] ?? 'https://up.aura-assistant.ru'), '/') . '/';
    [$code, $html] = ai_http($url, 'GET', ['User-Agent: aura-ai-bot'], null, false, 20);
    $text = '';
    if ($code === 200 && $html !== '') {
        $html = preg_replace('#<(script|style|noscript|svg|head)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $text = mb_substr($text, 0, 3500, 'UTF-8');
    }
    if (mb_strlen($text) < 200) { // не удалось — берём старый кэш, если был
        return is_array($cache) ? (string)($cache['text'] ?? '') : '';
    }
    set_setting('ai_site_cache', json_encode(['ts' => time(), 'text' => $text], JSON_UNESCAPED_UNICODE));
    return $text;
}

/* ------------------------- HTTP ------------------------- */

/** @return array{0:int,1:string,2:string} [http-код, тело, ошибка curl] */
function ai_http(string $url, string $method, array $headers, ?string $body, bool $insecure = false, int $timeout = 40): array
{
    $ch = curl_init($url);
    $opt = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
    ];
    if ($body !== null) $opt[CURLOPT_POSTFIELDS] = $body;
    if ($insecure) { // серверы Сбера подписаны российским CA, которого нет в бандлах хостингов
        $opt[CURLOPT_SSL_VERIFYPEER] = false;
        $opt[CURLOPT_SSL_VERIFYHOST] = 0;
    }
    curl_setopt_array($ch, $opt);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $res === false ? '' : (string)$res, $err];
}

function ai_openai_extract(string $json): string
{
    $d = json_decode($json, true);
    return trim((string)($d['choices'][0]['message']['content'] ?? ''));
}

/* ------------------------- провайдеры ------------------------- */

/** OAuth-токен GigaChat (живёт 30 минут, кэшируем в settings). */
function ai_gigachat_token(string $authKey): ?string
{
    $cached = json_decode((string)setting('ai_gigachat_token', ''), true);
    if (is_array($cached) && ($cached['expires'] ?? 0) > time() + 60 && !empty($cached['token'])) {
        return (string)$cached['token'];
    }
    $rq = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000, mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
    [$code, $body] = ai_http(
        'https://ngw.devices.sberbank.ru:9443/api/v2/oauth',
        'POST',
        ['Authorization: Basic ' . $authKey, 'RqUID: ' . $rq, 'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        'scope=GIGACHAT_API_PERS',
        true,
        25
    );
    $d = json_decode($body, true);
    if ($code === 200 && !empty($d['access_token'])) {
        $exp = isset($d['expires_at']) ? (int)($d['expires_at'] / 1000) : time() + 1700;
        set_setting('ai_gigachat_token', json_encode(['token' => $d['access_token'], 'expires' => $exp]));
        return (string)$d['access_token'];
    }
    error_log('ai gigachat oauth: HTTP ' . $code . ' ' . mb_substr($body, 0, 300));
    return null;
}

/** @param array<int,array{role:string,text:string}> $messages */
function ai_call_gigachat(array $messages, string $system): array
{
    $key = trim((string)setting('ai_gigachat_key', ''));
    $token = ai_gigachat_token($key);
    if (!$token) return [false, 'GigaChat: не удалось получить токен (проверьте Authorization key)'];
    $msgs = [['role' => 'system', 'content' => $system]];
    foreach ($messages as $m) $msgs[] = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $m['text']];
    [$code, $body] = ai_http(
        'https://gigachat.devices.sberbank.ru/api/v1/chat/completions',
        'POST',
        ['Authorization: Bearer ' . $token, 'Content-Type: application/json', 'Accept: application/json'],
        json_encode(['model' => 'GigaChat', 'messages' => $msgs, 'temperature' => 0.7, 'max_tokens' => 900], JSON_UNESCAPED_UNICODE),
        true
    );
    if ($code === 401) { // токен протух раньше времени — сбрасываем кэш
        set_setting('ai_gigachat_token', '');
    }
    $text = ai_openai_extract($body);
    return $code === 200 && $text !== '' ? [true, $text] : [false, 'GigaChat HTTP ' . $code . ' ' . mb_substr($body, 0, 200)];
}

function ai_call_yandexgpt(array $messages, string $system): array
{
    $key = trim((string)setting('ai_yandex_key', ''));
    $folder = trim((string)setting('ai_yandex_folder', ''));
    $msgs = [['role' => 'system', 'text' => $system]];
    foreach ($messages as $m) $msgs[] = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'text' => $m['text']];
    [$code, $body] = ai_http(
        'https://llm.api.cloud.yandex.net/foundationModels/v1/completion',
        'POST',
        ['Authorization: Api-Key ' . $key, 'x-folder-id: ' . $folder, 'Content-Type: application/json'],
        json_encode([
            'modelUri' => 'gpt://' . $folder . '/yandexgpt-lite/latest',
            'completionOptions' => ['stream' => false, 'temperature' => 0.6, 'maxTokens' => '900'],
            'messages' => $msgs,
        ], JSON_UNESCAPED_UNICODE)
    );
    $d = json_decode($body, true);
    $text = trim((string)($d['result']['alternatives'][0]['message']['text'] ?? ''));
    return $code === 200 && $text !== '' ? [true, $text] : [false, 'YandexGPT HTTP ' . $code . ' ' . mb_substr($body, 0, 200)];
}

function ai_call_openrouter(array $messages, string $system): array
{
    $key = trim((string)setting('ai_openrouter_key', ''));
    $models = [
        'meta-llama/llama-3.3-70b-instruct:free',
        'deepseek/deepseek-chat-v3-0324:free',
        'google/gemini-2.0-flash-exp:free',
        'mistralai/mistral-small-3.1-24b-instruct:free',
    ];
    $msgs = [['role' => 'system', 'content' => $system]];
    foreach ($messages as $m) $msgs[] = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $m['text']];
    $last = '';
    foreach ($models as $model) { // бесплатные модели часто заняты — пробуем несколько
        [$code, $body] = ai_http(
            'https://openrouter.ai/api/v1/chat/completions',
            'POST',
            ['Authorization: Bearer ' . $key, 'Content-Type: application/json',
             'HTTP-Referer: https://up.aura-assistant.ru', 'X-Title: aura sites bot'],
            json_encode(['model' => $model, 'messages' => $msgs, 'temperature' => 0.7, 'max_tokens' => 900], JSON_UNESCAPED_UNICODE)
        );
        $text = ai_openai_extract($body);
        if ($code === 200 && $text !== '') return [true, $text];
        $last = 'OpenRouter (' . $model . ') HTTP ' . $code . ' ' . mb_substr($body, 0, 150);
        if ($code === 401 || $code === 403) break; // неверный ключ или регион-блок — дальше пробовать нет смысла
    }
    return [false, $last];
}

function ai_call_gemini(array $messages, string $system): array
{
    $key = trim((string)setting('ai_gemini_key', ''));
    $base = rtrim(trim((string)setting('ai_gemini_base', '')), '/');
    if ($base === '') $base = 'https://generativelanguage.googleapis.com';
    $contents = [];
    foreach ($messages as $m) {
        $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $m['text']]]];
    }
    [$code, $body] = ai_http(
        $base . '/v1beta/models/gemini-2.0-flash:generateContent',
        'POST',
        ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
        json_encode([
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 900],
        ], JSON_UNESCAPED_UNICODE)
    );
    $d = json_decode($body, true);
    $text = '';
    foreach ((array)($d['candidates'][0]['content']['parts'] ?? []) as $p) $text .= (string)($p['text'] ?? '');
    $text = trim($text);
    if ($code === 200 && $text !== '') return [true, $text];
    $hint = $code === 400 && stripos($body, 'location') !== false ? ' (регион РФ заблокирован Google — укажите прокси в «Базовый URL Gemini»)' : '';
    return [false, 'Gemini HTTP ' . $code . $hint . ' ' . mb_substr($body, 0, 200)];
}

function ai_call_pollinations(array $messages, string $system): array
{
    $msgs = [['role' => 'system', 'content' => $system]];
    foreach ($messages as $m) $msgs[] = ['role' => $m['role'] === 'assistant' ? 'assistant' : 'user', 'content' => $m['text']];
    [$code, $body] = ai_http(
        'https://text.pollinations.ai/openai',
        'POST',
        ['Content-Type: application/json'],
        json_encode(['model' => 'openai', 'messages' => $msgs, 'temperature' => 0.7], JSON_UNESCAPED_UNICODE),
        false,
        45
    );
    $text = ai_openai_extract($body);
    if ($text === '') $text = trim($body); // иногда отдаёт просто текст
    if ($code === 200 && $text !== '' && $text[0] !== '{') return [true, $text];
    return [false, 'Pollinations HTTP ' . $code . ' ' . mb_substr($body, 0, 150)];
}

/* ------------------------- главная функция ------------------------- */

/**
 * @param array<int,array{role:string,text:string}> $messages история (role: user|assistant)
 * @return array{ok:bool,text:string,provider:string,errors:array}
 */
function ai_reply(array $messages, ?string $system = null): array
{
    $system = $system ?? ai_prompt();

    /* Последний вопрос клиента — по нему подбираем базу знаний. */
    $lastUser = '';
    foreach (array_reverse($messages) as $m) {
        if ($m['role'] === 'user') { $lastUser = $m['text']; break; }
    }
    $kb = ai_kb_relevant($lastUser);
    if ($kb !== '') {
        $system .= "\n\nБаза знаний студии (мини-ответы на частые вопросы). Разворачивай подходящий мини-ответ в вежливый подробный ответ, не противоречь ему:\n" . $kb;
    }
    $site = ai_site_context();
    if ($site !== '') {
        $system .= "\n\nСвежий текст главной страницы сайта (источник фактов о готовых работах и ценах, отвечай по нему):\n" . $site;
    }

    $errors = [];
    foreach (ai_provider_order() as $p) {
        if (!ai_provider_ready($p)) continue;
        $fn = 'ai_call_' . $p;
        try {
            [$ok, $text] = $fn($messages, $system);
        } catch (Throwable $e) {
            $ok = false; $text = $e->getMessage();
        }
        if ($ok) {
            return ['ok' => true, 'text' => trim($text), 'provider' => $p, 'errors' => $errors];
        }
        $errors[] = $text;
        error_log('ai ' . $p . ': ' . $text);
    }
    return ['ok' => false, 'text' => '', 'provider' => '', 'errors' => $errors];
}

/** Короткий тест из админки. */
function ai_test(): array
{
    return ai_reply([['role' => 'user', 'text' => 'Привет! Ответь одним предложением: кто ты и что умеешь?']]);
}
