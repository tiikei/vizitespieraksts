<?php

declare(strict_types=1);

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode' => true,
]);

header('Content-Type: application/json; charset=utf-8');

function env_or_default(string $key, string $default): string {
    $value = getenv($key);
    return $value === false ? $default : $value;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = env_or_default('DB_HOST', 'db');
    $name = env_or_default('DB_NAME', 'medical_appointments');
    $user = env_or_default('DB_USER', 'app_user');
    $pass = env_or_default('DB_PASS', 'app_password');

    $pdo = new PDO(
        "mysql:host={$host};dbname={$name};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    bootstrap_demo_data($pdo);
    return $pdo;
}

function ensure_column(PDO $pdo, string $table, string $column, string $ddl): void {
    $stmt = $pdo->prepare('SHOW COLUMNS FROM `' . $table . '` LIKE ?');
    $stmt->execute([$column]);
    if (!$stmt->fetch()) {
        $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN ' . $ddl);
    }
}

function bootstrap_demo_data(PDO $pdo): void {
    ensure_column($pdo, 'schedules', 'slot_minutes', 'slot_minutes INT NOT NULL DEFAULT 30 AFTER time_to');

    $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount > 0) {
        return;
    }

    $insertUser = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
    $insertDoctor = $pdo->prepare('INSERT INTO doctors (user_id, specialization) VALUES (?, ?)');
    $insertSchedule = $pdo->prepare('INSERT INTO schedules (doctor_id, schedule_date, time_from, time_to, slot_minutes) VALUES (?, ?, ?, ?, ?)');
    $insertAppointment = $pdo->prepare('INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, status, notes) VALUES (?, ?, ?, ?, ?, ?)');

    $insertUser->execute(['Admin User', 'admin@clinic.local', password_hash('Admin123!', PASSWORD_DEFAULT), 'admin']);

    $insertUser->execute(['Dr. Anna Kalniņa', 'anna.kalnina@clinic.local', password_hash('Doctor123!', PASSWORD_DEFAULT), 'doctor']);
    $doctorUser1 = (int) $pdo->lastInsertId();
    $insertDoctor->execute([$doctorUser1, 'Ģimenes ārsts']);
    $doctor1 = (int) $pdo->lastInsertId();

    $insertUser->execute(['Dr. Jānis Bērziņš', 'janis.berzins@clinic.local', password_hash('Doctor123!', PASSWORD_DEFAULT), 'doctor']);
    $doctorUser2 = (int) $pdo->lastInsertId();
    $insertDoctor->execute([$doctorUser2, 'Dermatologs']);
    $doctor2 = (int) $pdo->lastInsertId();

    $insertUser->execute(['Paciente Ilze Ozola', 'ilze.ozola@clinic.local', password_hash('Patient123!', PASSWORD_DEFAULT), 'patient']);
    $patient1 = (int) $pdo->lastInsertId();
    $insertUser->execute(['Pacients Kārlis Liepa', 'karlis.liepa@clinic.local', password_hash('Patient123!', PASSWORD_DEFAULT), 'patient']);
    $patient2 = (int) $pdo->lastInsertId();
    $insertUser->execute(['Paciente Laura Bērziņa', 'laura.berzina@clinic.local', password_hash('Patient123!', PASSWORD_DEFAULT), 'patient']);
    $patient3 = (int) $pdo->lastInsertId();

    $today = new DateTimeImmutable('today');
    foreach ([0, 1, 2] as $offset) {
        $date = $today->modify("+{$offset} day")->format('Y-m-d');
        $insertSchedule->execute([$doctor1, $date, '09:00:00', '12:00:00', 30]);
        $insertSchedule->execute([$doctor1, $date, '13:00:00', '15:00:00', 60]);
        $insertSchedule->execute([$doctor2, $date, '10:00:00', '14:00:00', 30]);
    }

    $insertAppointment->execute([$patient1, $doctor1, $today->format('Y-m-d'), '09:30:00', 'booked', 'Profilaktiska vizīte']);
    $insertAppointment->execute([$patient2, $doctor2, $today->modify('+1 day')->format('Y-m-d'), '10:30:00', 'booked', 'Ādas pārbaude']);
    $insertAppointment->execute([$patient3, $doctor1, $today->modify('+2 day')->format('Y-m-d'), '13:00:00', 'booked', 'Atkārtota konsultācija']);
}

function json_input(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function respond(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_auth(?string $role = null): array {
    if (!isset($_SESSION['user'])) {
        respond(401, ['error' => 'Nepieciešama autorizācija.']);
    }
    $user = $_SESSION['user'];
    if ($role !== null && $user['role'] !== $role) {
        respond(403, ['error' => 'Nepietiekamas piekļuves tiesības.']);
    }
    return $user;
}

function current_user_full(PDO $pdo): ?array {
    if (!isset($_SESSION['user']['id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, name, email, role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user']['id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function doctor_record_by_user(PDO $pdo, int $userId): ?array {
    $stmt = $pdo->prepare('SELECT d.id, d.specialization, u.name, u.email, u.id AS user_id
        FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.user_id = ?');
    $stmt->execute([$userId]);
    $doctor = $stmt->fetch();
    return $doctor ?: null;
}

function list_doctors(PDO $pdo): array {
    return $pdo->query('SELECT d.id, u.name, u.email, d.specialization
        FROM doctors d JOIN users u ON u.id = d.user_id ORDER BY u.name')->fetchAll();
}

function appointment_conflict(PDO $pdo, int $doctorId, string $date, string $time, ?int $excludeId = null): bool {
    $sql = 'SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND appointment_time = ? AND status = "booked"';
    $params = [$doctorId, $date, $time];
    if ($excludeId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn() > 0;
}

function time_to_minutes(string $time): int {
    [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));
    return ($h * 60) + $m;
}

function minutes_to_time(int $minutes): string {
    $hours = str_pad((string) intdiv($minutes, 60), 2, '0', STR_PAD_LEFT);
    $mins = str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    return "{$hours}:{$mins}:00";
}

function schedule_slot_starts(array $schedule): array {
    $slotMinutes = max(5, (int) ($schedule['slot_minutes'] ?? 30));
    $from = time_to_minutes((string) $schedule['time_from']);
    $to = time_to_minutes((string) $schedule['time_to']);
    $slots = [];

    for ($current = $from; $current + $slotMinutes <= $to; $current += $slotMinutes) {
        $slots[] = minutes_to_time($current);
    }

    return $slots;
}

function get_schedule_rows(PDO $pdo, int $doctorId, string $date): array {
    $stmt = $pdo->prepare('SELECT id, doctor_id, schedule_date, time_from, time_to, slot_minutes
        FROM schedules
        WHERE doctor_id = ? AND schedule_date = ?
        ORDER BY time_from');
    $stmt->execute([$doctorId, $date]);
    return $stmt->fetchAll();
}

function available_slots(PDO $pdo, int $doctorId, string $date): array {
    $schedules = get_schedule_rows($pdo, $doctorId, $date);
    if (!$schedules) {
        return [];
    }

    $bookedStmt = $pdo->prepare('SELECT appointment_time
        FROM appointments
        WHERE doctor_id = ? AND appointment_date = ? AND status = "booked"');
    $bookedStmt->execute([$doctorId, $date]);
    $booked = array_map(
        static fn($time) => substr((string) $time, 0, 8),
        $bookedStmt->fetchAll(PDO::FETCH_COLUMN)
    );
    $bookedMap = array_fill_keys($booked, true);

    $slots = [];
    foreach ($schedules as $schedule) {
        foreach (schedule_slot_starts($schedule) as $slot) {
            if (!isset($bookedMap[$slot])) {
                $slots[] = $slot;
            }
        }
    }

    sort($slots);
    return array_values(array_unique($slots));
}

function is_valid_slot(PDO $pdo, int $doctorId, string $date, string $time): bool {
    $normalized = strlen($time) === 5 ? $time . ':00' : $time;
    return in_array($normalized, available_slots($pdo, $doctorId, $date), true);
}

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$path = preg_replace('#^/api/?#', '', $path);
$path = trim((string) $path, '/');
$segments = $path === '' ? [] : explode('/', $path);
$input = json_input();

try {
    if ($method === 'GET' && $path === 'health') {
        respond(200, ['status' => 'ok']);
    }

    if ($method === 'POST' && $path === 'auth/register') {
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($name === '' || $email === '' || $password === '') {
            respond(422, ['error' => 'Visi lauki ir obligāti.']);
        }

        $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $check->execute([$email]);
        if ($check->fetch()) {
            respond(409, ['error' => 'Šāds e-pasts jau eksistē.']);
        }

        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, "patient")');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        respond(201, ['message' => 'Reģistrācija veiksmīga.']);
    }

    if ($method === 'POST' && $path === 'auth/login') {
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $stmt = $pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(401, ['error' => 'Nepareizs e-pasts vai parole.']);
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
        respond(200, ['user' => $_SESSION['user']]);
    }

    if ($method === 'POST' && $path === 'auth/logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        respond(200, ['message' => 'Izrakstīšanās veiksmīga.']);
    }

    if ($method === 'GET' && $path === 'auth/me') {
        $user = current_user_full($pdo);
        respond(200, ['user' => $user]);
    }

    if ($method === 'GET' && $path === 'doctors') {
        respond(200, ['doctors' => list_doctors($pdo)]);
    }

    if ($method === 'GET' && $segments[0] === 'doctors' && isset($segments[1]) && ($segments[2] ?? '') === 'schedules') {
        $doctorId = (int) ($segments[1] ?? 0);
        $stmt = $pdo->prepare('SELECT id, schedule_date, time_from, time_to, slot_minutes
            FROM schedules
            WHERE doctor_id = ?
            ORDER BY schedule_date, time_from');
        $stmt->execute([$doctorId]);
        respond(200, ['schedules' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $segments[0] === 'doctors' && isset($segments[1]) && ($segments[2] ?? '') === 'available-slots') {
        $doctorId = (int) ($segments[1] ?? 0);
        $date = trim((string) ($_GET['date'] ?? ''));
        if ($doctorId <= 0 || $date === '') {
            respond(422, ['error' => 'Nepieciešams ārsts un datums.']);
        }
        respond(200, ['slots' => available_slots($pdo, $doctorId, $date)]);
    }

    if ($method === 'GET' && $path === 'appointments/my') {
        $user = require_auth();
        if ($user['role'] !== 'patient') {
            respond(403, ['error' => 'Šī sadaļa pieejama tikai pacientam.']);
        }
        $stmt = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.status, a.notes,
            u.name AS doctor_name, d.specialization
            FROM appointments a
            JOIN doctors d ON d.id = a.doctor_id
            JOIN users u ON u.id = d.user_id
            WHERE a.patient_id = ?
            ORDER BY a.appointment_date, a.appointment_time');
        $stmt->execute([$user['id']]);
        respond(200, ['appointments' => $stmt->fetchAll()]);
    }

    if ($method === 'POST' && $path === 'appointments') {
        $user = require_auth('patient');
        $doctorId = (int) ($input['doctor_id'] ?? 0);
        $date = (string) ($input['appointment_date'] ?? '');
        $time = (string) ($input['appointment_time'] ?? '');
        $notes = trim((string) ($input['notes'] ?? ''));

        if ($doctorId <= 0 || $date === '' || $time === '') {
            respond(422, ['error' => 'Ārsts, datums un laiks ir obligāti.']);
        }

        $normalizedTime = strlen($time) === 5 ? $time . ':00' : $time;

        $scheduleStmt = $pdo->prepare('SELECT COUNT(*) FROM schedules
            WHERE doctor_id = ? AND schedule_date = ?');
        $scheduleStmt->execute([$doctorId, $date]);
        if ((int) $scheduleStmt->fetchColumn() === 0) {
            respond(422, ['error' => 'Izvēlētajā datumā ārstam nav grafika.']);
        }

        if (!is_valid_slot($pdo, $doctorId, $date, $normalizedTime)) {
            respond(422, ['error' => 'Izvēlētais laiks nav derīgs slots. Izvēlies tikai pieejamos apaļos laikus.']);
        }

        if (appointment_conflict($pdo, $doctorId, $date, $normalizedTime)) {
            respond(409, ['error' => 'Izvēlētais laiks jau ir aizņemts.']);
        }

        $stmt = $pdo->prepare('INSERT INTO appointments (patient_id, doctor_id, appointment_date, appointment_time, status, notes)
            VALUES (?, ?, ?, ?, "booked", ?)');
        $stmt->execute([$user['id'], $doctorId, $date, $normalizedTime, $notes === '' ? null : $notes]);
        respond(201, ['message' => 'Vizīte veiksmīgi pieteikta.']);
    }

    if ($method === 'DELETE' && $segments[0] === 'appointments' && isset($segments[1])) {
        $user = require_auth();
        $appointmentId = (int) $segments[1];
        if ($user['role'] === 'patient') {
            $stmt = $pdo->prepare('UPDATE appointments SET status = "cancelled" WHERE id = ? AND patient_id = ?');
            $stmt->execute([$appointmentId, $user['id']]);
        } elseif ($user['role'] === 'admin') {
            $stmt = $pdo->prepare('DELETE FROM appointments WHERE id = ?');
            $stmt->execute([$appointmentId]);
        } else {
            respond(403, ['error' => 'Šī darbība nav atļauta.']);
        }
        respond(200, ['message' => 'Darbība veiksmīgi izpildīta.']);
    }

    if ($method === 'GET' && $path === 'doctor/appointments') {
        $user = require_auth('doctor');
        $doctor = doctor_record_by_user($pdo, $user['id']);
        if (!$doctor) {
            respond(404, ['error' => 'Ārsta profils nav atrasts.']);
        }
        $stmt = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.status, a.notes,
            p.name AS patient_name, p.email AS patient_email
            FROM appointments a
            JOIN users p ON p.id = a.patient_id
            WHERE a.doctor_id = ?
            ORDER BY a.appointment_date, a.appointment_time');
        $stmt->execute([$doctor['id']]);
        respond(200, ['appointments' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $path === 'doctor/schedules') {
        $user = require_auth('doctor');
        $doctor = doctor_record_by_user($pdo, $user['id']);
        $stmt = $pdo->prepare('SELECT id, schedule_date, time_from, time_to, slot_minutes
            FROM schedules
            WHERE doctor_id = ?
            ORDER BY schedule_date, time_from');
        $stmt->execute([$doctor['id']]);
        respond(200, ['schedules' => $stmt->fetchAll()]);
    }

    if ($method === 'POST' && $path === 'doctor/schedules') {
        $user = require_auth('doctor');
        $doctor = doctor_record_by_user($pdo, $user['id']);
        $date = (string) ($input['schedule_date'] ?? '');
        $from = (string) ($input['time_from'] ?? '');
        $to = (string) ($input['time_to'] ?? '');
        $slotMinutes = (int) ($input['slot_minutes'] ?? 30);
        if ($date === '' || $from === '' || $to === '') {
            respond(422, ['error' => 'Visi grafika lauki ir obligāti.']);
        }
        if (!in_array($slotMinutes, [30, 60], true)) {
            respond(422, ['error' => 'Atļauti tikai 30 vai 60 minūšu sloti.']);
        }
        $stmt = $pdo->prepare('INSERT INTO schedules (doctor_id, schedule_date, time_from, time_to, slot_minutes)
            VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$doctor['id'], $date, $from, $to, $slotMinutes]);
        respond(201, ['message' => 'Grafika ieraksts pievienots.']);
    }

    if (($method === 'PUT' || $method === 'DELETE') && $segments[0] === 'doctor' && ($segments[1] ?? '') === 'schedules' && isset($segments[2])) {
        $user = require_auth('doctor');
        $doctor = doctor_record_by_user($pdo, $user['id']);
        $scheduleId = (int) $segments[2];
        if ($method === 'PUT') {
            $slotMinutes = (int) ($input['slot_minutes'] ?? 30);
            if (!in_array($slotMinutes, [30, 60], true)) {
                respond(422, ['error' => 'Atļauti tikai 30 vai 60 minūšu sloti.']);
            }
            $stmt = $pdo->prepare('UPDATE schedules
                SET schedule_date = ?, time_from = ?, time_to = ?, slot_minutes = ?
                WHERE id = ? AND doctor_id = ?');
            $stmt->execute([
                (string) ($input['schedule_date'] ?? ''),
                (string) ($input['time_from'] ?? ''),
                (string) ($input['time_to'] ?? ''),
                $slotMinutes,
                $scheduleId,
                $doctor['id'],
            ]);
            respond(200, ['message' => 'Grafika ieraksts atjaunināts.']);
        }
        $stmt = $pdo->prepare('DELETE FROM schedules WHERE id = ? AND doctor_id = ?');
        $stmt->execute([$scheduleId, $doctor['id']]);
        respond(200, ['message' => 'Grafika ieraksts dzēsts.']);
    }

    if ($method === 'GET' && $path === 'admin/users') {
        require_auth('admin');
        $users = $pdo->query('SELECT id, name, email, role, created_at FROM users ORDER BY created_at DESC')->fetchAll();
        respond(200, ['users' => $users]);
    }

    if ($method === 'GET' && $path === 'admin/appointments') {
        require_auth('admin');
        $appointments = $pdo->query('SELECT a.id, a.appointment_date, a.appointment_time, a.status, a.notes,
            p.name AS patient_name, du.name AS doctor_name, d.specialization
            FROM appointments a
            JOIN users p ON p.id = a.patient_id
            JOIN doctors d ON d.id = a.doctor_id
            JOIN users du ON du.id = d.user_id
            ORDER BY a.appointment_date, a.appointment_time')->fetchAll();
        respond(200, ['appointments' => $appointments]);
    }

    if ($method === 'POST' && $path === 'admin/doctors') {
        require_auth('admin');
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $specialization = trim((string) ($input['specialization'] ?? ''));
        if ($name === '' || $email === '' || $password === '' || $specialization === '') {
            respond(422, ['error' => 'Visi lauki ir obligāti.']);
        }
        $pdo->beginTransaction();
        $userStmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, "doctor")');
        $userStmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $userId = (int) $pdo->lastInsertId();
        $doctorStmt = $pdo->prepare('INSERT INTO doctors (user_id, specialization) VALUES (?, ?)');
        $doctorStmt->execute([$userId, $specialization]);
        $pdo->commit();
        respond(201, ['message' => 'Ārsts veiksmīgi pievienots.']);
    }

    if ($method === 'PUT' && $segments[0] === 'admin' && ($segments[1] ?? '') === 'appointments' && isset($segments[2])) {
        require_auth('admin');
        $appointmentId = (int) $segments[2];
        $status = (string) ($input['status'] ?? 'booked');
        $stmt = $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ?');
        $stmt->execute([$status, $appointmentId]);
        respond(200, ['message' => 'Vizīte atjaunināta.']);
    }

    respond(404, ['error' => 'Maršruts nav atrasts.']);
} catch (Throwable $e) {
    respond(500, ['error' => 'Servera kļūda.', 'details' => env_or_default('APP_ENV', 'production') === 'development' ? $e->getMessage() : null]);
}
