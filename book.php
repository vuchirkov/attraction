<?php
// Разрешаем CORS (если форма и API на разных доменах)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

// Обрабатываем только POST запросы
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Метод не разрешен']);
    exit;
}

// Получаем JSON из тела запроса
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Некорректные данные']);
    exit;
}

// Данные из формы
$lot_number = htmlspecialchars(trim($input['lotNumber'] ?? 'Не указан'));
$name = htmlspecialchars(trim($input['name'] ?? ''));
$phone = htmlspecialchars(trim($input['phone'] ?? ''));
$comment = htmlspecialchars(trim($input['comment'] ?? ''));
$contact_method = htmlspecialchars(trim($input['contact_method'] ?? 'Звонок'));

// Проверка обязательных полей
if (empty($name) || empty($phone)) {
    http_response_code(400);
    echo json_encode(['error' => 'Заполните имя и телефон']);
    exit;
}

// === НАСТРОЙКИ БД ===
$host = 'localhost';
$dbname = 'ваша_база';
$user = 'ваш_пользователь';
$pass = 'ваш_пароль';

// === НАСТРОЙКИ MAX ===
// Вставьте ваш токен бота и ID чата (или ваш user_id)
$MAX_BOT_TOKEN = 'ваш_токен_бота';
$MAX_USER_ID = 'ваш_user_id'; // Кому отправлять уведомление

try {
    // 1. Подключение к БД и сохранение
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->prepare("INSERT INTO t_booking (id_lot, client_name, client_phone, comment, contact_method) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$lot_number, $name, $phone, $comment, $contact_method]);

    // 2. Отправка уведомления в MAX
    $messageText = "🔔 Новая заявка на бронирование!\n\n"
                 . "Участок: {$lot_number}\n"
                 . "Имя: {$name}\n"
                 . "Телефон: {$phone}\n"
                 . "Способ связи: {$contact_method}\n"
                 . "Комментарий: " . ($comment ? $comment : 'Нет');

    // API MAX (отправка сообщения пользователю)
    // Внимание: замените URL, если у MAX изменился эндпоинт
    $maxUrl = "https://platform-api2.max.ru/messages?user_id={$MAX_USER_ID}";

    $postData = json_encode([
        'text' => $messageText
    ]);

    $ch = curl_init($maxUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: {$MAX_BOT_TOKEN}",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Для локальных тестов
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Если MAX вернул ошибку, можно записать в лог, но пользователю все равно показываем успех
    if ($httpCode !== 200) {
        error_log("Ошибка MAX API: " . $response);
    }

    // 3. Ответ пользователю
    echo json_encode(['success' => true, 'message' => 'Заявка сохранена']);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()]);
}
