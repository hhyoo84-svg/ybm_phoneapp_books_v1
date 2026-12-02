<?php
/**
 * @file app_common/common/header.php
 * @description 라우트·팝업·탭 설정을 브라우저에 전달하고, 접속 환경에 따라 상단 헤더와 공통 리소스를 출력한다.
 * @author 장창일
 * @since 2026-10-29
 * @updated 2026-11-20
 *
 */
// 현재 화면과 탭·팝업 정의를 준비한다. 아래에서 초기 탭과 첫 조회 조건을 결정할 때 사용한다.
require __DIR__ . '/router.php';

$forwardedPrefix = $_SERVER['HTTP_X_FORWARDED_PREFIX'] ?? '';
$forwardedPrefix = rtrim((string) parse_url($forwardedPrefix, PHP_URL_PATH), '/');

// 공통 base에는 현재 사이트 안의 경로만 사용한다.
if (!preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $forwardedPrefix)) {
    $forwardedPrefix = '';
}

$ybmBase = $forwardedPrefix . $ybmBasePath . '/';

// 요청 헤더에서 회원 ID, 업체 코드, X-BASEURL을 읽는다. 아래에서 API 접두 경로를 결정한다.
require __DIR__ . '/../../app/common/user.php';

// API는 업체 루트 경로를 우선 사용하고, 없으면 기존 전달 경로를 사용한다.
$apiPrefix = $forwardedPrefix;
if (preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $apiBaseUrl)) {
    $apiPrefix = $apiBaseUrl;
}

// 초기 HTML부터 실제 진입 탭을 표시해 스크립트 실행 전 수강중으로 깜박이지 않게 한다.
$ybmInitialStatus = 0;
$ybmTabPage = $ybmPage;
if (!empty($ybmPanels[$ybmPage]['completedTab']) && ($_GET['mode'] ?? '') === 'end') {
  $ybmTabPage = 'completed';
}
$ybmInitialStatus = (int) array_search($ybmTabPage, array_keys($ybmCourseTabs), true);


// 앱은 네이티브 상단을 사용한다. 구르미 UA가 뒤에 붙어도 앱 식별자를 포함하면 적용한다.
$ybmUserAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$ybmNativeApp = preg_match('/VideoCall_(?:iOS|AOS)\b/i', $ybmUserAgent) === 1;
$ybmMobile = $ybmNativeApp || preg_match('/Android|iPhone|iPad|iPod|Mobile/i', $ybmUserAgent) === 1;

header('Cache-Control: private, no-store');
?>
<!DOCTYPE html>
<html lang="ko" data-theme="light"<?php echo preg_match('/VideoCall_iOS\b/i', $ybmUserAgent) === 1 ? ' data-app="ios"' : ''; ?>
<?php 
    // 화면별 클래스 정리
    if ($ybmPage === 'review') {
      echo ' class="review-route-pending"';
    } elseif ($ybmPage === 'report') {
      echo ' class="report-route-pending"';
    } elseif ($ybmPage === 'ai-history') {
      echo ' class="ai-history-route-pending"';
    } 
?>>
<head>
<meta charset="UTF-8">
<base href="<?php echo htmlspecialchars($ybmBase, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light">
<title>전화영어 클래스룸(와옹이)</title>
<script>
window.YBM_ENTRY_PATH = location.pathname;
window.YBM_COURSE_TABS = <?php echo json_encode($ybmCourseTabs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
window.YBM_SCHEDULE_PAGES = <?php echo json_encode($ybmSchedulePages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
window.YBM_ROUTES = <?php echo json_encode($ybmRoutes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
window.YBM_PANELS = <?php echo json_encode($ybmPanels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;
</script>
<?php // API 설정을 브라우저에 전달하고, 대상 화면의 첫 강좌 목록을 후속 스크립트보다 먼저 요청한다. ?>
<?php require __DIR__ . '/../../app/common/api-start.php'; ?>
<script src="js/common/function.js?v=<?php echo filemtime(__DIR__ . '/../../js/common/function.js'); ?>"></script>

<!-- 공통 문서 헤더: 메타 정보 · 제목 · CSS 로딩 순서를 관리한다. -->
<link rel="stylesheet" href="css/tokens.css">
<link rel="stylesheet" href="css/base.css">
<link rel="stylesheet" href="css/components.css">
<link rel="stylesheet" href="css/shell.css?v=<?php echo filemtime(__DIR__ . '/../../css/shell.css'); ?>">
<link rel="stylesheet" href="css/classroom.css?v=<?php echo filemtime(__DIR__ . '/../../css/classroom.css'); ?>">
<link rel="stylesheet" href="css/schedule.css?v=<?php echo filemtime(__DIR__ . '/../../css/schedule.css'); ?>">
<link rel="stylesheet" href="css/popup.css?v=<?php echo filemtime(__DIR__ . '/../../css/popup.css'); ?>">
<link rel="stylesheet" href="css/settings.css?v=<?php echo filemtime(__DIR__ . '/../../css/settings.css'); ?>">
<link rel="stylesheet" href="css/runtime.css">
<?php if ($memberType === 'B2B') { ?>
<link rel="stylesheet" href="/csdemo/ver09/resource/css/phone-app-header.css" charset="utf-8">
<?php } ?>
<!-- Axios → runtime → Alpine 순서로 DOM 파싱 후 실행. 팝업 HTML 로더는 예정 탭에서 제외한다. -->
<script defer src="js/vendor/axios.min.js"></script>
<script defer src="js/common/runtime.js"></script>

<?php 
  if ($ybmPage !== 'upcoming') { 
?>

<script src="js/common/popup-loader.js?v=<?php echo filemtime(__DIR__ . '/../../js/common/popup-loader.js'); ?>"></script>

<?php 
  } 
?>

<script defer src="js/vendor/alpine.min.js"></script>
</head>
<body<?php if ($ybmNativeApp && basename($_SERVER["SCRIPT_NAME"] ?? "") === "classroom.php" && ($_GET["voip"] ?? "") === "1" && is_string($_GET["lesson_id"] ?? null) && ctype_digit($_GET["lesson_id"])) { echo ' id="voip-entry" style="visibility:hidden"'; } ?>>

<div class="stage<?php if ($memberType === 'B2B' && $ybmPage !== 'schedule') { echo ' stage-b2b'; } ?>" x-data="learningApp">
<!-- ======================================================================
     app_common/common/header.php
     앱 상단 : 로고 · 화면 제목 · 과정 안내 · 설정 + 클래스룸 탭(수강중/예정/종료)
     사용 : 공통 셸. 접속 환경 및 회원 유형 설정으로 노출 제어
     CSS : shell.css
     JS  : shell.js / runtime.js
     ====================================================================== -->
  <div class="topbar-sticky">
<?php 
  if ($memberType === 'B2B') {
?>
    <div class="ybm-b2b-classroom-header"></div>
    <script src="/csdemo/ver09/resource/js/phone-app-header.js?baseUrl=/csdemo" charset="utf-8"></script>
<?php
  } elseif (!$ybmNativeApp) {
?>
    <header class="classroom-topbar" data-shell-header>
      <a class="classroom-logo" href="app/" aria-label="클래스룸 홈으로 이동" style="text-decoration:none;">
        <img class="classroom-logo-img" src="images/logo-ybm-phone.png" alt="와이비엠 전화화상"
             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
        <div class="classroom-logo-fallback"><span class="y"></span><span class="b1"></span><span class="b2"></span><span class="b3"></span></div>
      </a>
      <span class="classroom-topbar-title" x-text="shellTitle">클래스룸</span>
      <div class="classroom-topbar-actions"><?php if ($memberType === 'B2C') { ?>
      <a class="classroom-topbar-info" href="http://m.phone.ybmclass.com/phone/telenglish/index_v3.asp?openExternal=1" style="text-decoration:none;">
        과정 안내
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
      </a>
      <?php } ?></div>
    </header>
<?php 
  } 
?>
    <nav class="tabs classroom-tabs" data-variant="line" data-rc-tabs aria-label="수강 상태">
      <!-- 수강 상태별 강좌 목록: ing / pre / end -->
<?php 
  foreach (array_values($ybmCourseTabs) as $ybmTabIndex => $ybmTab) {
        $ybmTabActive = $ybmTabIndex === $ybmInitialStatus;
?>
      <button type="button"<?php if ($ybmTabActive) {echo ' class="on"';} ?> data-i="<?php echo $ybmTabIndex; ?>" data-mode="<?php echo $ybmTab['mode']; ?>" aria-pressed="<?php if ($ybmTabActive) { echo 'true'; } else { echo 'false'; } ?>"><?php echo $ybmTab['label']; ?></button>
<?php 
  } 
?>
      <span class="ind" style="transform:translateX(<?php echo $ybmInitialStatus * 100; ?>%)"></span>
    </nav>
  </div>
<script>
// 초기 화면을 공통 셸에 전달한다.

window.YBM_INITIAL_PAGE = <?php echo json_encode($ybmPage, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR); ?>;

</script>
<?php // 강좌·일정 조회와 학습 콘텐츠 이동에 쓰는 공통 함수를 제공한다. ?>
<?php require __DIR__ . '/../../app/common/app.php'; ?>
<?php // 공통 함수가 준비된 뒤 Alpine 강좌 스토어와 수업 카드 상태를 등록한다. 본문과 팝업에서 함께 참조한다. ?>
<?php require __DIR__ . '/../../app/classroom/classroom-state.php'; ?>
<script src="js/core.js?v=<?php echo filemtime(__DIR__ . '/../../js/core.js'); ?>"></script>
<!-- 디자인 원본은 화면별로 로드하고, API 연동 초기화는 각 PHP의 script에서 등록한다. -->
<?php if (in_array($ybmPage, ['classroom', 'schedule', 'settings'], true)) { ?>
<script src="js/<?php echo $ybmPage; ?>.js?v=<?php echo filemtime(__DIR__ . '/../../js/' . $ybmPage . '.js'); ?>"></script>
<?php } ?>
