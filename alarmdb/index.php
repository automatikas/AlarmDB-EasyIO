<?php
/*
 * AlarmDB <https://github.com/automatikas/AlarmDB-EasyIO>
 * AlarmDB web interface
 *
 * @author     Andrius Jasiulionis <automatikas@gmail.com>
 * @copyright  Copyright (c) 2017, Andrius Jasiulionis
 * @license    MIT
 * @version    2.10.0
 */

set_include_path(__DIR__ . '/../../app' . PATH_SEPARATOR . get_include_path());
require_once __DIR__ . '/../../app/base_controller.php';
final class YsAlarmDbPage extends BaseController {
    protected function signinRequired() { return true; }
    protected function featureId() { return 'alarmdb'; }
}
$page = new YsAlarmDbPage();
$page->run();
$user = $page->curUser();
if (!$user || $_SERVER['REQUEST_METHOD'] !== 'GET') exit;
if (!$user->isAdmin()) {
    $access = new FeatureAccessControl();
    if (!$access->canUserAccess($_SESSION['user_id'], 'alarmdb')) { http_response_code(403); exit; }
}
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php $page->echoPageTitle('AlarmDB'); ?></title>
<link rel="stylesheet" href="css/bootstrap.min.css">
<link rel="stylesheet" href="css/daterangepicker.css">
<link rel="stylesheet" href="css/alarmdb.css">
<script>window.csrf_token = <?php echo json_encode($page->getCsrfToken(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="../../js/jquery-3.7.1.min.js"></script>
<script src="../../js/jquery-migrate-3.5.0.min.js"></script>
<script src="../../js/csrf-helper.js"></script>
<script src="js/bootstrap.min.js"></script>
<script src="js/moment.min.js"></script>
<script src="js/daterangepicker.js"></script>
<script src="js/alarmdb.js?v=2.10.0"></script>
</head>
<body>
<div class="container-fluid">
  <div class="navbar" id="alarmdb-menu" hidden>
    <div class="navbar-inner">
      <a id="home_nav_btn" class="brand" href="<?php echo htmlspecialchars($page->utilityUrl(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"><?php echo htmlspecialchars($page->utilityLabel(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></a>
    </div>
  </div>
  <div class="alert alert-danger" id="ys-status" role="alert" hidden></div>
</div>
<div id="myAlarmContainer" class="container-fluid" data-account="<?php echo htmlspecialchars($user->attr('name'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"></div>
</body>
</html>
