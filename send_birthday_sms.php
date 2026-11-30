<?php

// ============================================================
// КОНФИГУРАЦИЯ
// ============================================================

define('BIRTHDAY_PERSON', [
    'full_name'   => 'Анна Николаевна Шульц',
    'first_name'  => 'Анна',
    'patronymic'  => 'Николаевна',
    'birth_date'  => '1978-02-29',
    'birth_place' => 'г. Владивосток',
    'address'     => 'г. Елизово, ул. Ленина, д. 2, кв. 3',
    'phone'       => '+7XXXXXXXXXX', // Укажите номер телефона
]);

// API SMS-шлюза
define('SMS_API_KEY', '');          // Ключ API вашего SMS-шлюза
define('SMS_API_URL', '');          // URL API (например, https://api.sms.ru/sms/send)
define('SMS_SENDER', 'SMSBirthday'); // Имя отправителя

// RSS-каналы для новостей
define('NEWS_RSS_FEEDS', [
    'https://lenta.ru/rss',
    'https://news.google.com/rss?hl=ru&gl=RU&ceid=RU:ru',
    'https://rbc.ru/rss/gateway/news.rbc.ru',
]);

// Время отправки (обед)
define('SEND_TIME_H', 12);
define('SEND_TIME_I', 0);
define('SEND_TIME_S', 0);

// ============================================================
// ФУНКЦИИ ДЛЯ ТЕСТИРОВАНИЯ (БЕЗ API-КЛЮЧЕЙ)
// ============================================================

/**
 * Тест: проверка, сегодня ли день рождения
 */
function test_is_birthday_today(): bool
{
    $birthDate = new DateTime(BIRTHDAY_PERSON['birth_date']);
    $today     = new DateTime('today');

    $isBirthday = ($birthDate->format('m-d') === $today->format('m-d'));

    // 29 февраля — поздравляем 28 февраля или 1 марта
    if (!$isBirthday && $birthDate->format('m-d') === '02-29') {
        $isBirthday = ($today->format('m-d') === '02-28' || $today->format('m-d') === '03-01');
    }

    return $isBirthday;
}

/**
 * Тест: расчёт возраста
 */
function test_calculate_age(): int
{
    $birthDate = new DateTime(BIRTHDAY_PERSON['birth_date']);
    $today     = new DateTime('today');

    $age = $today->diff($birthDate)->y;
    return $age;
}

/**
 * Тест: генерация текста поздравления (без отправки)
 */
function test_generate_greeting_message(string $news = ''): string
{
    $age = test_calculate_age();
    $firstName = BIRTHDAY_PERSON['first_name'];
    $patronymic = BIRTHDAY_PERSON['patronymic'];

    $message = "Уважаемая {$firstName} {$patronymic}!";
    $message .= "\n\nПоздравляем Вас с днём рождения!";
    $message .= "\n\nЖелаем крепкого здоровья, счастья и благополучия!";
    $message .= "\nПусть каждый день приносит радость и улыбки!";

    if (!empty($news)) {
        $message .= "\n\n📰 Новости дня:\n" . $news;
    }

    return $message;
}

/**
 * Тест: получение новостей (без отправки)
 */
function test_fetch_news(): string
{
    $news = fetch_hot_news();
    return $news ?: 'Новостей пока нет.';
}

/**
 * Тест: симуляция отправки SMS
 */
function test_send_sms_simulation(): array
{
    $message = test_generate_greeting_message(test_fetch_news());
    $phone = BIRTHDAY_PERSON['phone'];

    $result = [
        'phone'   => $phone,
        'message' => $message,
        'length'  => mb_strlen($message, 'UTF-8'),
        'parts'   => ceil(mb_strlen($message, 'UTF-8') / 160),
        'simulated' => true,
        'note'      => 'SMS не отправлена. Заполните SMS_API_KEY и SMS_API_URL для реальной отправки.',
    ];

    return $result;
}

// ============================================================
// ФУНКЦИЯ ПОЛУЧЕНИЯ НОВОСТЕЙ
// ============================================================

/**
 * Получение горячих новостей сегодняшнего дня из RSS-лент
 */
function fetch_hot_news(): string
{
    $newsItems = [];

    foreach (NEWS_RSS_FEEDS as $feedUrl) {
        $items = fetchRSSFeed($feedUrl);
        if ($items) {
            $newsItems = array_merge($newsItems, $items);
        }
    }

    // Берём топ-5 новостей
    $newsItems = array_slice($newsItems, 0, 5);

    $newsText = '';
    foreach ($newsItems as $index => $item) {
        $newsText .= ($index + 1) . ". " . $item . "\n";
    }

    return trim($newsText);
}

/**
 * Загрузка и парсинг RSS-ленты
 */
function fetchRSSFeed(string $url): array
{
    $items = [];

    if (!extension_loaded('simplexml')) {
        return $items;
    }

    $context = stream_context_create([
        'http' => [
            'timeout'        => 10,
            'user_agent'     => 'BirthdaySMS/1.0',
            'follow_location' => 1,
        ],
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
        ],
    ]);

    $xmlContent = @file_get_contents($url, false, $context);
    if ($xmlContent === false) {
        return $items;
    }

    $xml = @simplexml_load_string($xmlContent);
    if ($xml === false) {
        return $items;
    }

    // Извлечение элементов из разных форматов RSS/Atom
    $elements = [];
    if (isset($xml->channel->item)) {
        // RSS 2.0
        foreach ($xml->channel->item as $item) {
            $title = (string) $item->title;
            if (!empty($title) && mb_strlen($title) > 10) {
                $elements[] = $title;
            }
        }
    } elseif (isset($xml->entry)) {
        // Atom
        foreach ($xml->entry as $entry) {
            $title = (string) $entry->title;
            if (!empty($title) && mb_strlen($title) > 10) {
                $elements[] = $title;
            }
        }
    } elseif (isset($xml->rss->channel->item)) {
        // RSS через rss->channel->item
        foreach ($xml->rss->channel->item as $item) {
            $title = (string) $item->title;
            if (!empty($title) && mb_strlen($title) > 10) {
                $elements[] = $title;
            }
        }
    }

    return $elements;
}

// ============================================================
// ФУНКЦИЯ ОТПРАВКИ SMS
// ============================================================

/**
 * Формирование текста поздравления
 */
function generateGreetingMessage(string $news = ''): string
{
    $age = calculateAge();
    $firstName = BIRTHDAY_PERSON['first_name'];
    $patronymic = BIRTHDAY_PERSON['patronymic'];
    $birthPlace = BIRTHDAY_PERSON['birth_place'];
    $address = BIRTHDAY_PERSON['address'];

    $message = "Уважаемая {$firstName} {$patronymic}!";
    $message .= "\n\nОт всего сердца поздравляем Вас с днём рождения!";
    $message .= "\n\n{$age} лет — прекрасная пора! Вы родились в прекрасном городе {$birthPlace},";
    $message .= " и сейчас живёте по адресу: {$address}.";
    $message .= "\n\nЖелаем крепкого здоровья, неиссякаемой энергии,";
    $message .= " семейного тепла и уюта, исполнения всех желаний!";
    $message .= "\nПусть каждый день будет наполнен радостью, любовью и благополучием!";

    if (!empty($news)) {
        $message .= "\n\n📰 Горячие новости дня:\n" . $news;
    }

    $message .= "\n\nС уважением и наилучшими пожеланиями! 🎉";

    return $message;
}

/**
 * Расчёт возраста
 */
function calculateAge(): int
{
    $birthDate = new DateTime(BIRTHDAY_PERSON['birth_date']);
    $today     = new DateTime('today');
    return $today->diff($birthDate)->y;
}

/**
 * Проверка, сегодня ли день рождения
 */
function isBirthdayToday(): bool
{
    $birthDate = new DateTime(BIRTHDAY_PERSON['birth_date']);
    $today     = new DateTime('today');

    $isBirthday = ($birthDate->format('m-d') === $today->format('m-d'));

    // 29 февраля — поздравляем 28 февраля или 1 марта в не-високосные годы
    if (!$isBirthday && $birthDate->format('m-d') === '02-29') {
        $isBirthday = ($today->format('m-d') === '02-28' || $today->format('m-d') === '03-01');
    }

    return $isBirthday;
}

/**
 * Отправка SMS через API
 */
function sendSMS(string $phone, string $message): array
{
    $result = [
        'success' => false,
        'message' => '',
        'error'   => '',
    ];

    // Проверка API-ключей
    if (empty(SMS_API_KEY) || empty(SMS_API_URL)) {
        $result['error'] = 'API-ключи не настроены. Используйте test_send_sms_simulation() для тестирования.';
        $result['simulated'] = true;
        $result['phone'] = $phone;
        $result['message'] = $message;
        return $result;
    }

    // Формирование POST-запроса (адаптируйте под ваш SMS-шлюз)
    $postData = http_build_query([
        'API_ACCESS_KEY' => SMS_API_KEY,
        'TO'             => $phone,
        'MSG'            => $message,
        'FROM'           => SMS_SENDER,
    ]);

    $context = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => 'Content-Type: application/x-www-form-urlencoded' . PHP_EOL,
            'content' => $postData,
            'timeout' => 30,
        ],
    ]);

    $response = @file_get_contents(SMS_API_URL, false, $context);

    if ($response === false) {
        $result['error'] = 'Ошибка при отправке SMS через API.';
        return $result;
    }

    // Парсинг ответа (адаптируйте под формат вашего провайдера)
    $result['response'] = $response;
    $result['success'] = true;
    $result['message'] = 'SMS успешно отправлена.';

    return $result;
}

// ============================================================
// ОСНОВНАЯ ЛОГИКА
// ============================================================

/**
 * Основная функция отправки поздравления
 */
function sendBirthdayGreeting(): array
{
    $result = [
        'birthday_check' => false,
        'time_check'     => false,
        'news'           => '',
        'message'        => '',
        'sms_result'     => [],
    ];

    // Проверка: сегодня ли день рождения?
    if (!isBirthdayToday()) {
        $result['birthday_check'] = false;
        return $result;
    }

    $result['birthday_check'] = true;

    // Проверка: сейчас ли обед (SEND_TIME)?
    $now = new DateTime();
    $timeCheck = ($now->format('H') === SEND_TIME_H && $now->format('i') === SEND_TIME_I);

    if (!$timeCheck) {
        $result['time_check'] = false;
        $result['note'] = "Сейчас {$now->format('H:i')}. Отправка запланирована на "
                        . sprintf('%02d:%02d', SEND_TIME_H, SEND_TIME_I) . ".";
        return $result;
    }

    $result['time_check'] = true;

    // Получение новостей
    $news = fetch_hot_news();
    $result['news'] = $news;

    // Генерация поздравления
    $message = generateGreetingMessage($news);
    $result['message'] = $message;

    // Отправка SMS
    $smsResult = sendSMS(BIRTHDAY_PERSON['phone'], $message);
    $result['sms_result'] = $smsResult;

    return $result;
}

/**
 * Режим тестирования
 */
function runTests(): void
{
    echo "═══════════════════════════════════════════════════════\n";
    echo "  ТЕСТИРОВАНИЕ — SMS поздравление с днём рождения\n";
    echo "═══════════════════════════════════════════════════════\n\n";

    // 1. Проверка дня рождения
    echo "1. Проверка: сегодня ли день рождения?\n";
    $isBirthday = test_is_birthday_today();
    echo "   День рождения сегодня: " . ($isBirthday ? '✅ ДА' : '❌ НЕТ') . "\n\n";

    // 2. Расчёт возраста
    echo "2. Расчёт возраста:\n";
    $age = test_calculate_age();
    echo "   Возраст: {$age} лет\n\n";

    // 3. Новости
    echo "3. Горячие новости сегодня:\n";
    echo "   ─────────────────────────────────────\n";
    $news = test_fetch_news();
    echo $news . "\n";
    echo "   ─────────────────────────────────────\n\n";

    // 4. Текст поздравления
    echo "4. Текст поздравления:\n";
    echo "   ─────────────────────────────────────\n";
    $message = test_generate_greeting_message($news);
    echo $message . "\n";
    echo "   ─────────────────────────────────────\n\n";
    echo "   Длина: " . mb_strlen($message, 'UTF-8') . " символов\n";
    echo "   Количество SMS-частей: " . ceil(mb_strlen($message, 'UTF-8') / 160) . "\n\n";

    // 5. Симуляция отправки
    echo "5. Симуляция отправки SMS:\n";
    $simResult = test_send_sms_simulation();
    echo "   Номер: {$simResult['phone']}\n";
    echo "   Длина: {$simResult['length']} символов\n";
    echo "   Частей: {$simResult['parts']}\n";
    echo "   Статус: {$simResult['note']}\n\n";

    echo "═══════════════════════════════════════════════════════\n";
    echo "  Тестирование завершено.\n";
    echo "═══════════════════════════════════════════════════════\n";
}

// ============================================================
// ЗАПУСК
// ============================================================

$mode = $_GET['mode'] ?? $_SERVER['argv'][1] ?? 'send';

if ($mode === 'test' || $mode === 'тест') {
    // Режим тестирования
    runTests();
} else {
    // Режим отправки
    echo "Проверка времени и дня рождения...\n";
    $result = sendBirthdayGreeting();

    if (!$result['birthday_check']) {
        echo "Сегодня не день рождения Анны Николаевны.\n";
        exit(0);
    }

    if (!$result['time_check']) {
        echo $result['note'] . "\n";
        exit(0);
    }

    echo "День рождения! Отправка поздравления...\n";
    echo "Новостей: " . ($result['news'] ? 'загружены' : 'нет новостей') . "\n";
    echo "Сообщение: " . mb_strlen($result['message'], 'UTF-8') . " символов\n";

    if ($result['sms_result']['success']) {
        echo "✅ SMS отправлена успешно!\n";
    } else {
        echo "❌ Ошибка: " . $result['sms_result']['error'] . "\n";
    }
}
