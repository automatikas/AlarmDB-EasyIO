<?php
/*
 * AlarmDB <https://github.com/automatikas/AlarmDB-EasyIO>
 * AlarmDB API for the EasyIO Web App and Sedona
 *
 * @author     Andrius Jasiulionis <automatikas@gmail.com>
 * @copyright  Copyright (c) 2017, Andrius Jasiulionis
 * @license    MIT
 * @version    2.10.0
 */

set_include_path(__DIR__ . '/../../app' . PATH_SEPARATOR . get_include_path());
require_once __DIR__ . '/../../app/base_controller.php';

// Web App 1.26.11.02 supplies YYYY-MM-DD. The controller model expects UTC seconds.
// Normalize that one input representation for both expiry checks without changing the saved record.
final class YsAlarmDbKeyRecord extends AuthKeys {
    public function attr($name) {
        $value = parent::attr($name);
        if ($name === 'expired_at' && is_string($value) &&
            preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value) === 1) {
            return $value . ' 00:00:00';
        }
        return $value;
    }
}

final class YsAlarmDbApi extends BaseController {
    protected function signinRequired() { return true; }
    protected function featureId() { return 'alarmdb'; }
    private $deviceAuthenticated = false;

    private function deviceCommand() {
        return ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['www-command'] ?? '') === 'alarmdb-ping')
            || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['www-command'] ?? '') === 'alarmdb-add');
    }

    private function hasKey() {
        return array_key_exists('auth_key', $_GET) || array_key_exists('auth_key', $_POST);
    }

    protected function sameHostAuthFree() {
        return $this->deviceCommand() && !$this->hasKey()
            && ($_SERVER['REMOTE_ADDR'] ?? '') === '127.0.0.1'
            && ($_SERVER['SERVER_ADDR'] ?? '') === '127.0.0.1'
            && !isset($_SERVER['HTTP_FORWARDED']) && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])
            && !isset($_SERVER['HTTP_ORIGIN']) && !isset($_SERVER['HTTP_SEC_FETCH_SITE'])
            && $this->isLocalRequest();
    }

    protected function authKeyRequired() {
        return $this->deviceCommand() && !$this->sameHostAuthFree();
    }

    protected function csrfProtected() {
        // Only a verified, sessionless machine operation uses key authentication.
        return !($this->deviceAuthenticated && $this->deviceCommand());
    }

    public function run() {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        if (isset($_GET['authkey']) || isset($_POST['authkey']) ||
            ($this->hasKey() && !$this->deviceCommand())) {
            $this->problem(403, 'Unsupported AlarmDB key request');
            return;
        }
        if ($this->authKeyRequired()) {
            if (!$this->hasKey()) {
                $this->problem(401, 'AlarmDB authentication required');
                return;
            }
            if (!empty($_COOKIE) || !empty($_SERVER['HTTP_COOKIE']) ||
                isset($_SERVER['HTTP_AUTHORIZATION']) || isset($_SERVER['HTTP_ORIGIN']) ||
                isset($_SERVER['HTTP_SEC_FETCH_SITE'])) {
                $this->problem(403, 'Device authentication only');
                return;
            }
        }
        parent::run();
    }

    private function validDeviceKey() {
        if (!FeatureControl::instance()->isEnabled('AuthKey')) return false;
        $query = $_GET['auth_key'] ?? null;
        $body = $_POST['auth_key'] ?? null;
        // ajsoAlarmDB 2.0.0.25 duplicates the key in the URL and form on POST.
        $key = $body ?? $query;
        if (!is_string($key) || $key === '' || strlen($key) > 256 || trim($key) !== $key) return false;
        if ($query !== null && $body !== null &&
            (!is_string($query) || !hash_equals($key, $query))) return false;
        $record = new YsAlarmDbKeyRecord();
        if (!$record->find($key)) return false;
        $stored = $record->attr('key');
        $until = $record->attr('expired_at');
        if (!is_string($stored) || !hash_equals($stored, $key) || !is_string($until)) return false;
        $utc = new DateTimeZone('UTC');
        $expiry = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $until, $utc);
        return $expiry !== false && $expiry->format('Y-m-d H:i:s') === $until
            && $expiry > new DateTimeImmutable('now', $utc) && $record->isExpired() === false;
    }

    // The controller calls this hook before dispatch. Do not assign a user or log in an admin.
    protected function handleAuthKey() {
        if (!$this->authKeyRequired()) return false;
        try {
            $allowed = $this->validDeviceKey();
        } catch (Throwable $e) {
            $this->problem(503, 'AlarmDB key validation unavailable');
            return true;
        }
        if (!$allowed) {
            $this->problem(403, 'AlarmDB authentication failed');
            return true;
        }
        $this->deviceAuthenticated = true;
        $this->handleRequest();
        return true;
    }

    protected function doAjaxGet() { $this->doGet(); }
    protected function doAjaxPost() { $this->doPost(); }
    protected function doGet() { $this->serve($_GET); }
    protected function doPost() { $this->serve($_POST); }

    private function problem($code, $message) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('error'=>$message, 'sessionExpired'=>false));
    }

    private function serve($raw) {
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: application/json; charset=utf-8');
        $device = $this->sameHostAuthFree() || ($this->deviceAuthenticated && $this->deviceCommand());
        if (($this->deviceCommand() || $this->hasKey()) && !$device) {
            $this->problem(403, 'AlarmDB device authentication required');
            return;
        }
        $user = null;
        if (!$device) {
            $user = $this->curUser();
            if (!$user || !$this->isSignedin()) {
                $this->problem(403, 'Controller session required'); return;
            }
            if (!$user->isAdmin()) {
                $access = new FeatureAccessControl();
                if (!$access->canUserAccess($_SESSION['user_id'], $this->featureId())) {
                    $this->problem(403, 'AlarmDB permission required'); return;
                }
            }
        }
        foreach ($raw as $value) {
            if (!is_string($value)) {
                $this->problem(400, 'Expected scalar fields'); return;
            }
        }
        try {
            define('YS_ALARMDB_REQUEST', true);
            require_once __DIR__ . '/alarmdb_controller.php';
            $input = $this->getInputs($raw);
            $cmd = $input['www-command'];
            if ($cmd === 'alarmdb-add' && !$device) {
                $this->problem(403, 'Sedona input only'); return;
            }
            if (in_array($cmd,array('alarmdb-get','alarmdb-ackn','alarmdb-noteadd','alarmdb-noteget','alarmdb-delete'),true)
                    && !preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $input['id'] ?? '')) {
                $this->problem(400, 'Check selection'); return;
            }
            if ($cmd === 'alarmdb-ackn' || $cmd === 'alarmdb-noteadd') {
                $author = $user->attr('name');
                if (!is_string($author) || trim($author) === '') {
                    $this->problem(403, 'Missing controller account name'); return;
                }
                $input['ackn_user'] = $author;
            }
            require_once __DIR__ . '/alarmdb_model.php';
            $api = new UI_controler();
            $method = substr($cmd,8);
            $api->$method($input);
            $data = $api->returnData;
            if ($cmd === 'alarmdb-get' && $input['format'] === 'csv' && !empty($data['alarms'])) {
                header('Content-Type: text/csv; charset=utf-8');
                $stream = fopen('php://output', 'w');
                $this->writeAlarmRows($stream, $data['alarms']);
                fclose($stream);
                return;
            }
            if ($cmd === 'alarmdb-add' && isset($data['error'])) http_response_code(400);
            $data['sessionExpired'] = $device ? false : $this->isSessionExpired();
            echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (RuntimeException $e) {
            $this->problem(503, 'AlarmDB storage unavailable. Check directory access, disk space and alarm.db schema.');
        } catch (Throwable $e) {
            $this->problem(500, 'AlarmDB request failed.');
        }
    }

    private function writeAlarmRows($stream, $rows) {
            if (empty($rows)) return;
            $keys = array_keys($rows[0]);
            foreach (array_keys($keys, 'notes') as $key) {
                unset($keys[$key]);
            }
            fputcsv($stream, $keys, ',', '"', '\\');
            foreach ($rows as $row) {
                unset($row['notes']);
                fputcsv($stream, $row, ',', '"', '\\');
            }
        }

    private function getInputs($raw) {
        $perm = new UI_permissions();
        if (!isset($raw['www-command']) || !$perm->whitelistCommands($_SERVER['REQUEST_METHOD'], $raw['www-command'])) {
            $this->problem(400, 'Unsupported AlarmDB command');
            exit;
        }
        $input = array('www-command'=>$raw['www-command']);
        foreach (array('id','dateFrom','dateTo','priority','value','text','date','adate','tags') as $key) {
            if (isset($raw[$key]) && $raw[$key] !== '') $input[$key] = $raw[$key];
        }
        $input['activeAlarmFilter'] = ($raw['activeAlarmFilter'] ?? '') === 'true';
        $input['format'] = ($raw['format'] ?? '') === 'csv' ? 'csv' : 'json';
        return $input;
    }
}
$controller = new YsAlarmDbApi();
$controller->run();
