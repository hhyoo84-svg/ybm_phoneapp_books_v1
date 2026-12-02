<?php
/**
 * @file app/classroom/classroom.php
 * @description 수강중 강좌의 입장 카드, 예습, 수업 리뷰, 월말 평가서와 학습 질문 진입점을 표시한다.
 * @author 장창일
 * @since 2026-10-29
 * @updated 2026-11-20
 * @sections 01 진입값·초기 설정 / 02 API 조회·상태 관리 / 03 사용자 동작 / 04 화면 HTML / 05 이벤트 연결
 * @note Alpine 객체의 상태·메서드와 YBMP 등록 순서는 함께 유지한다. HTML 전후 이벤트는 DOM 준비 시점에 맞춰 등록한다.
 *
 */
/* 01. 진입값·초기 설정 */
require __DIR__ . '/../../app_common/common/header.php';
?>




<script>

function formatShortDate(value) {
  var match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value || ''));
  if (!match) {
    return String(value || '');
  }
  var date = new Date(match[0] + 'T00:00:00Z');
  return Number(match[2]) + '.' + Number(match[3]) + '(' + '일월화수목금토'[date.getUTCDay()] + ')';
}

/* 02. API 조회·상태 관리 */
/* ======================================================================
   클래스룸
   화면 상태·이벤트·초기 조회 → 기능별 처리 함수
   YBMP 등록 순서와 외부 호출 이름은 유지한다.
   ====================================================================== */

// API 수업 카드는 classroom-state.php가 관리하므로 디자인의 예시 타이머는 실행하지 않는다.
YBMP.replace(10, '입장 카드 카운트다운 · 예습 유도 팝업', function () {});

/* ==================================================
 * 클래스룸 — 상태·이벤트·초기 조회
 * ================================================== */

YBMP.replace(80, '수강중 강좌 스와이프', function () {
  /* ==================================================
   * 클래스룸 — 상태·이벤트·초기 조회
   * ================================================== */

  var sw = document.getElementById('courseSwiper');
  if (!sw) {
    return;
  }

  var slides = Array.prototype.slice.call(sw.querySelectorAll('.course-slide'));

  var live = document.getElementById('liveCard');

  var cur = 0;
  var t = null;

  // 가로 스크롤 요소의 높이는 유지하고 바깥 영역만 조절해 iOS 스냅 이동·제목 잘림을 방지한다.
  sw.style.alignItems = 'flex-start';
  var courseWrap = sw.parentElement;
  var courseHeightObserver;
  if (window.ResizeObserver) {
    courseHeightObserver = new ResizeObserver(syncCourseHeight);
  } else {
    courseHeightObserver = null;
  }

  function syncCourseHeight() {
    var slide = slides[cur];
    var height;
    if (slide) {
      height = Math.ceil(slide.getBoundingClientRect().height);
    } else {
      height = 0;
    }
    if (height) {
      courseWrap.style.height = height + 'px';
    } else {
      courseWrap.style.removeProperty('height');
    }
  }

  function observeCourseHeight() {
    if (courseHeightObserver) {
      courseHeightObserver.disconnect();
      slides.forEach(function (slide) {
        courseHeightObserver.observe(slide);
      });
    }
    syncCourseHeight();
  }

  observeCourseHeight();
  window.addEventListener('resize', syncCourseHeight);

  document.addEventListener('ybm:coursesloaded', function () {
    clearTimeout(t);
    slides = Array.prototype.slice.call(sw.querySelectorAll('.course-slide'));

    var selectedId = Alpine.store('selectedCourse').lesson_id;

    var index = Alpine.store('activeCourses').courses.findIndex(function (course) {
      return String(course.lesson_id) === String(selectedId);
    });
    if (index >= 0) {
      cur = index;
    } else {
      cur = 0;
    }
    observeCourseHeight();
    if (slides.length) {
      sw.scrollLeft = target(cur);
    } else {
      sw.scrollLeft = 0;
    }
    resetPane();
    document.dispatchEvent(new CustomEvent('coursechange', {
      detail: cur
    }));
  });

  document.addEventListener('ybm:select-course-index', function (event) {
    var index = Number(event.detail);
    if (!slides[index]) {
      return;
    }
    sw.scrollLeft = target(index);
    setActive(index, true);
  });

  var area = document.getElementById('scrollArea');

  var timeline = area && area.querySelector(':scope > .timeline');

  var panes = [live, timeline].filter(Boolean);

  var raf = 0;

  sw.addEventListener('scroll', function () {
    if (!raf) {
      raf = requestAnimationFrame(follow);
    }
  }, {
    passive: true
  });

  sw.addEventListener('scroll', function () {
    clearTimeout(t);
    t = setTimeout(function () {
      var x = sw.scrollLeft;
      var best = 0;
      var bd = 1e9;
      slides.forEach(function (sl, i) {
        var d = Math.abs(target(i) - x);
        if (d < bd) {
          bd = d;
          best = i;
        }
      });
      setActive(best);
    }, 60);
  }, {
    passive: true
  });

  var drag = null;

  sw.addEventListener('dragstart', function (e) {
    e.preventDefault();
  });

  sw.addEventListener('pointerdown', function (e) {
    if (e.pointerType !== 'mouse' || e.button !== 0) {
      return;
    }
    drag = {
      x: e.clientX,
      left: sw.scrollLeft,
      start: cur,
      moved: false
    };
    sw.classList.add('dragging');
  });

  window.addEventListener('pointermove', function (e) {
    if (!drag) {
      return;
    }

    var dx = e.clientX - drag.x;
    if (Math.abs(dx) > 4) {
      drag.moved = true;
    }
    sw.scrollLeft = drag.left - dx;
  });

  window.addEventListener('pointerup', function (e) {
    if (!drag) {
      return;
    }

    var dx = e.clientX - drag.x;
    var d = drag;
    drag = null;
    if (!slides.length) {
      sw.classList.remove('dragging');
      return;
    }

    var idx = d.start;
    if (dx < -sw.clientWidth * 0.15) {
      idx = Math.min(slides.length - 1, d.start + 1);
    } else if (dx > sw.clientWidth * 0.15) {
      idx = Math.max(0, d.start - 1);
    }
    sw.scrollTo({
      left: target(idx),
      behavior: 'smooth'
    });
    setTimeout(function () {
      sw.classList.remove('dragging');
    }, 450);
    if (d.moved) {

      var block = function (ev) {
        ev.stopPropagation();
        ev.preventDefault();
      };

      sw.addEventListener('click', block, true);
      setTimeout(function () {
        sw.removeEventListener('click', block, true);
      }, 60);
    }
  });
  if (!area) {
    return;
  }

  var tg = null;

  area.addEventListener('pointerdown', function (e) {
    if (slides.length < 2 || e.pointerType === 'mouse' || !panes.some(function (pn) {
      return pn.contains(e.target);
    })) {
      return;
    }
    tg = {
      id: e.pointerId,
      x: e.clientX,
      y: e.clientY,
      left: sw.scrollLeft,
      start: cur,
      mode: null,
      t: Date.now()
    };
  });

  area.addEventListener('pointermove', function (e) {
    if (!tg || e.pointerId !== tg.id) {
      return;
    }

    var dx = e.clientX - tg.x;
    var dy = e.clientY - tg.y;
    if (!tg.mode) {
      if (Math.abs(dx) < 8 && Math.abs(dy) < 8) {
        return;
      }
      if (Math.abs(dx) > Math.abs(dy) * 1.2) {
        tg.mode = 'x';
      } else {
        tg.mode = 'y';
      }
      if (tg.mode === 'x') {
        sw.classList.add('dragging');
      }
    }
    if (tg.mode === 'x') {
      sw.scrollLeft = tg.left - dx;
    }
  });

  area.addEventListener('pointerup', endTouch);

  area.addEventListener('pointercancel', endTouch);
  /* ==================================================
   * 선택 강좌의 수업 카드·스와이프 상태
   * ================================================== */

  /* ==================================================
   * 데이터 조회·갱신
   * ================================================== */

  /* ==================== 클래스룸 처리 함수 ==================== */

  /* ---------- 선택 강좌의 입장 카드 표시 ---------- */
  function fillLive(idx) {
    document.getElementById('liveLessonTitle').textContent = textBreaks(slides[idx].getAttribute('data-lesson'));
    document.getElementById('liveLessonNum').textContent = slides[idx].getAttribute('data-lesson-num');
    document.getElementById('liveWhen').textContent = slides[idx].getAttribute('data-when') || '';
  }

  /* ---------- 선택 강좌·페이지 표시 갱신 ---------- */
  function setActive(idx, instant) {
    if (!slides.length || !slides[idx]) {
      return;
    }
    if (idx === cur) {
      return;
    }
    cur = idx;
    syncCourseHeight();
    document.dispatchEvent(new CustomEvent('coursechange', {
      detail: idx
    }));
    if (sw.dataset.api === 'true') {
      return;
    }
    if (instant) {
      fillLive(idx);
      return;
    }
    live.classList.add('swapping');
    setTimeout(function () {
      fillLive(idx);
      live.classList.remove('swapping');
    }, 180);
  }

  /* ---------- 스크롤 위치에서 가까운 강좌 계산 ---------- */
  function nearest(x) {
    var n = 0;
    var bd = 1e9;
    slides.forEach(function (sl, i) {
      var d = Math.abs(target(i) - x);
      if (d < bd) {
        bd = d;
        n = i;
      }
    });
    return n;
  }

  /* ---------- 강좌 전환 애니메이션 초기화 ---------- */
  function resetPane() {
    if (!area) {
      return;
    }
    area.classList.remove('pane-moving');
    area.style.removeProperty('--pane-x');
  }

  /* ---------- 가로 스크롤에 맞춰 강좌 내용 이동 ---------- */
  function follow() {
    raf = 0;
    if (!area || !slides.length) {
      resetPane();
      return;
    }

    var x = sw.scrollLeft;
    var n = nearest(x);
    var off = x - target(n);

    var stepDirection;
    if (off >= 0) {
      stepDirection = 1;
    } else {
      stepDirection = -1;
    }
    var nb = Math.max(0, Math.min(slides.length - 1, n + (stepDirection)));

    var w = Math.abs(target(nb) - target(n)) || sw.clientWidth;

    var p = Math.max(-0.5, Math.min(0.5, off / w));
    if (n !== cur) {
      setActive(n, true);
    }
    if (Math.abs(p) < 0.004) {
      resetPane();
      return;
    }
    area.classList.add('pane-moving');
    area.style.setProperty('--pane-x', (-p * w).toFixed(1) + 'px');
  }

  /* ---------- 터치 종료 후 선택 강좌 확정 ---------- */
  function endTouch(e) {
    if (!tg || e.pointerId !== tg.id) {
      return;
    }

    var g = tg;
    tg = null;
    if (g.mode !== 'x') {
      return;
    }
    if (!slides.length) {
      sw.classList.remove('dragging');
      resetPane();
      return;
    }

    var dx = e.clientX - g.x;
    var fast = Math.abs(dx) / Math.max(1, Date.now() - g.t) > 0.45;
    var idx = g.start;
    if (dx < -sw.clientWidth * 0.2 || fast && dx < -24) {
      idx = Math.min(slides.length - 1, g.start + 1);
    } else if (dx > sw.clientWidth * 0.2 || fast && dx > 24) {
      idx = Math.max(0, g.start - 1);
    }
    sw.scrollTo({
      left: target(idx),
      behavior: 'smooth'
    });
    setTimeout(function () {
      sw.classList.remove('dragging');
    }, 450);

    var block = function (ev) {
      ev.stopPropagation();
      ev.preventDefault();
    };

    area.addEventListener('click', block, true);
    setTimeout(function () {
      area.removeEventListener('click', block, true);
    }, 60);
  }

  /* ---------- 강좌 슬라이드 이동 위치 계산 ---------- */
  function target(i) {
    var max = sw.scrollWidth - sw.clientWidth;
    if (i === slides.length - 1) {
      return max;
    } else {
      return Math.min(max, slides[i].offsetLeft - slides[0].offsetLeft);
    }
  }
});
YBMP.replace(120, '클래스룸 탭(예정·종료 목록) · 출석현황 연결', function () {

  /* ==================================================
   * 클래스룸 — 상태·이벤트·초기 조회
   * ================================================== */
  window.attOpen = function () {
    document.dispatchEvent(new CustomEvent('ybm:attendance-open'));
  };
  document.getElementById('attOpenBtn').addEventListener('click', window.attOpen);
  document.getElementById('liveCalBtn').addEventListener('click', function () {
    var nav = document.querySelector('.nav-item[data-nav="schedule"]');
    if (nav) {
      nav.click();
    }
  });

  document.addEventListener('coursechange', function (e) {
    applyCourse(e.detail);
  });
  applyCourse(0);
  /* ==================================================
   * 주니어 첨삭 버튼 노출
   * ================================================== */

  /* ==================== 클래스룸 처리 함수 ==================== */

  /* ---------- 강좌 유형에 맞춰 첨삭 버튼 표시 ---------- */
  function applyCourse(idx) {
    var slides = document.querySelectorAll('#courseSwiper .course-slide');

    var corr = document.getElementById('ctaCorrection');
    if (slides[idx] && corr) {
      corr.hidden = slides[idx].getAttribute('data-junior') !== '1';
    }
  }
});
YBMP.replace(270, '클래스룸 재배치(예습 로드맵 · 입장 카드 · 첨삭)', function () {
  /* ==================================================
   * 클래스룸 — 상태·이벤트·초기 조회
   * ================================================== */

  var block = $('#prepBlock');
  if (block) {
    var flow = block.querySelector('#flow');
    var steps = [].slice.call(flow.querySelectorAll('.classroom-step'));
    var path = flow.querySelector('svg.link path');

    function draw() {
      var fr = flow.getBoundingClientRect();
      if (!fr.width) {
        return;
      }
      flow.querySelector('svg.link').setAttribute('viewBox', '0 0 ' + fr.width + ' ' + fr.height);

      var pts = steps.filter(function (s) {
        return !s.hidden;
      }).map(function (s) {
        var r = s.querySelector('.classroom-step-marker').getBoundingClientRect();
        return {
          x: r.left + r.width / 2 - fr.left,
          y: r.bottom - 4 - fr.top
        };
      });
      if (pts.length < 2) {
        path.setAttribute('d', '');
        return;
      }

      var d = 'M' + pts[0].x.toFixed(1) + ' ' + pts[0].y.toFixed(1);
      for (var i = 1; i < pts.length; i++) {
        var a = pts[i - 1];
        var c = pts[i];
        var my = (a.y + c.y) / 2;
        d += ' C ' + a.x.toFixed(1) + ' ' + my.toFixed(1) + ', ' + c.x.toFixed(1) + ' ' + my.toFixed(1) + ', ' + c.x.toFixed(1) + ' ' + c.y.toFixed(1);
      }
      path.setAttribute('d', d);
    }

    var prepDrawFrame = null;
    var prepDrawTimer = null;

    function refresh() {
      if (prepDrawFrame !== null) {
        return;
      }
      prepDrawFrame = requestAnimationFrame(function () {
        prepDrawFrame = null;
        draw();
        clearTimeout(prepDrawTimer);
        prepDrawTimer = setTimeout(draw, 320);
      });
    }

    var prepGeneration = 0;
    var prepController = null;
    var prepKey = '';
    var prepContent = null;
    var prepReady = false;
    var prepAvailabilityReady = false;
    var prepScId = '';
    var prepStatusReady = false;
    var hasTodayLesson = null;
    var noClassMessage = '';

    var prepFields = {
      lesson: 'book_view',
      review: 'pre_lesson',
      ai: 'ai_view'
    };

    // 기획서 24P: 콘텐츠 조합·완료 상태별 4개 문구 중 조회 시 하나를 선택한다.
    var prepMessages = {
      "all": {
        "incomplete": [
          "수업의 몰입도를 높이는 스마트한 습관! 교재와 예습, AI 대화로 오늘의 클래스를 가볍게 예열해 보세요.",
          "완벽한 수업을 위한 완벽한 삼박자! 교재 훑어보기, 예습, AI 대화로 탄탄하게 시동을 걸어볼까요?",
          "오늘 배울 내용, 미리 친해져 볼까요? 교재·예습·AI 대화로 남들보다 한 발짝 먼저 시작해 보세요.",
          "지식 충전 완료를 향한 길! 교재 프리뷰부터 예습, AI 대화까지 알차게 끝내고 가볍게 입장해 주세요."
        ],
        "complete": [
          "사전학습 완료! 꼼꼼하게 준비한 만큼 오늘 수업도 훨씬 알차게 채워질 거예요. 잠시 후 뵙겠습니다!",
          "준비성 만렙 달성! 교재부터 AI 대화까지 완벽하게 마스터했으니, 오늘 수업 주인공은 바로 나예요.",
          "이렇게까지 꼼꼼히 준비했다고요? 오늘 수업은 안 봐도 꿀잼 예약입니다. 멋져요!",
          "모든 관문을 클리어했어요! 완벽하게 예열된 두뇌로 오늘의 클래스를 신나게 즐겨보세요."
        ]
      },
      "pair": {
        "incomplete": [
          "더 즐겁고 자신감 있는 수업을 위해, 간단한 사전학습으로 미리 준비해 보세요.",
          "수업 시간의 여유를 만드는 비결! 잠깐의 사전학습으로 오늘 클래스를 내 편으로 만들어 보세요.",
          "시작이 반이라면, 사전학습은 나머지 반! 가벼운 마음으로 오늘의 준비 운동을 시작해 볼까요?",
          "오늘 수업의 꿀잼 포인트를 미리 발견해 보세요. 알찬 사전학습이 기다리고 있어요!"
        ],
        "complete": [
          "사전학습 클리어! 탄탄한 준비 덕분에 오늘 수업이 훨씬 더 재미있어질 거예요.",
          "준비 운동 끝, 이제 실전입니다! 예습으로 다져진 내공을 수업에서 마음껏 펼쳐보세요.",
          "시작하기도 전에 이미 멋진 활약이 기대되는 걸요? 알찬 준비로 자신감 업!",
          "척척척 준비를 끝낸 당신! 오늘 수업은 가벼운 마음으로 즐기기만 하면 돼요."
        ]
      },
      "book": {
        "incomplete": [
          "수업 시간에 당황하지 않도록, 오늘의 교재를 미리 훑어보고 여유롭게 시작해 보세요.",
          "눈으로 먼저 쓱 훑어보기만 해도 수업 이해도가 쑥쑥 올라가요. 교재 프리뷰 타임!",
          "오늘 어떤 내용이 기다리고 있을까요? 교재를 가볍게 넘겨보며 호기심을 깨워보세요.",
          "가벼운 눈팅만으로도 충분해요! 오늘의 교재 미리보기로 수업의 긴장감을 낮춰보세요."
        ],
        "complete": [
          "예습 완료! 수업을 맞이할 준비가 멋지게 끝났어요. 기분 좋은 마음으로 입장해 주세요!",
          "미리 보기에 진심인 당신! 예습이라는 치트키를 쥐고 멋지게 수업으로 향해볼까요?",
          "수업의 흐름을 꿰뚫어 볼 준비 완료! 가볍게 훑어본 내공이 오늘 빛을 발할 거예요.",
          "시작 전 예습 클리어! 여유로운 마음으로 오늘의 교실 문을 두드려 보세요."
        ]
      }
    };
    var prepMessageKey = '';
    var prepMessage = '';

    var noClassMessages = [
      '오늘 하루도 열심히 달려온 당신, 배움의 즐거움을 만끽할 시간이에요!',
      '실수는 배움의 과정일 뿐! 오늘도 호기심 가득한 눈으로 즐겁게 참여해 봐요.',
      '준비됐나요? 오늘도 새로운 지식과 만나는 짜릿한 순간으로 여러분을 초대합니다.',
      '조금 서툴러도 괜찮아요. 중요한 건 오늘 한 걸음 더 성장하고 있다는 사실이니까요!',
      '집중력 스위치 ON! 오늘 수업도 가볍게 부숴버릴 준비 되셨나요?',
      '당신의 속도에 맞춰 언제나 응원할게요. 오늘도 힘차게 클래스로 고고!'
    ];

    var prepStatus = document.createElement('p');
    prepStatus.id = 'prepAvailabilityState';
    prepStatus.className = 'modal-guide';
    prepStatus.setAttribute('aria-live', 'polite');
    flow.before(prepStatus);

    function progress() {
      var vis = steps.filter(function (s) {
        return !s.hidden;
      });

      var badge = $('#s3PrepProgress', block);

      var done = vis.filter(function (s) {
        return s.dataset.completed === 'true';
      }).length;
      if (prepAvailabilityReady && prepStatusReady && vis.length) {
        badge.textContent = done + '/' + vis.length;
      } else {
        badge.textContent = '—';
      }
      if (prepStatusReady) {
        badge.title = '선택 수업의 예습 상태입니다.';
      } else {
        badge.title = '예습 상태를 확인하는 중입니다.';
      }

      var ids = vis.map(function (s) {
        return s.dataset.stepId;
      });

      // 기획서 24P: 제공되는 콘텐츠의 API 완료값이 모두 Y일 때만 완료 문구를 표시한다.
      // lesson=book_view, review=pre_lesson, ai=ai_view. 미제공 콘텐츠는 판단에서 제외한다.
      var completed = prepAvailabilityReady && prepStatusReady && vis.length > 0 && done === vis.length;
      var group;
      if (ids.includes('lesson') && ids.includes('review') && ids.includes('ai')) {
        group = 'all';
      } else if (ids.includes('lesson') && (ids.includes('review') || ids.includes('ai'))) {
        group = 'pair';
      } else if (ids.length === 1 && ids[0] === 'lesson') {
        group = 'book';
      } else {
        group = '';
      }
      var message = '제공되는 학습 콘텐츠를 확인해 보세요.';
      if (group && prepAvailabilityReady && prepStatusReady && hasTodayLesson !== false) {
        var messageKey = group + ':' + completed;
        if (messageKey !== prepMessageKey) {
          var completionKey;
          if (completed) {
            completionKey = 'complete';
          } else {
            completionKey = 'incomplete';
          }
          var choices = prepMessages[group][completionKey];
          prepMessage = choices[Math.floor(Math.random() * choices.length)];
          prepMessageKey = messageKey;
        }
        message = prepMessage;
      }
      if (hasTodayLesson === false) {
        message = noClassMessage;
      }
      var encourageMessage;
      if (prepReady) {
        encourageMessage = message;
      } else {
        encourageMessage = '학습 콘텐츠를 확인하고 있습니다.';
      }
      $('#prepEncourageText', block).textContent = encourageMessage;
    }
    steps.forEach(function (st) {
      var id = st.getAttribute('data-step-id');

      function toggle() {
        st.setAttribute('data-active', String(st.getAttribute('data-active') !== 'true'));
        refresh();
      }
      st.querySelector('.classroom-step-marker').addEventListener('click', toggle);
      [].forEach.call(st.querySelectorAll('.classroom-step-title-chip, .classroom-step-done-chip'), function (c) {
        c.addEventListener('click', toggle);
      });
      [].forEach.call(st.querySelectorAll('.classroom-popup-go'), function (b) {
        b.addEventListener('click', async function (e) {
          if (!prepReady || st.dataset.ready !== 'true' || st.hidden) {
            return;
          }
          e.stopPropagation();
          if (st.dataset.saving === 'true') {
            return;
          }

          var open = {
            lesson: window.openTodayBook,
            review: window.openTodayPrelearning,
            ai: window.openTodayAi
          }[id];
          if (!open) {
            return;
          }

          var generation = prepGeneration;
          var scId = prepScId;

          var lessonId = Alpine.store('selectedCourse').ybm_lesson_id;

          var companyCode = Alpine.store('myClassContext').company_code;
          st.dataset.saving = 'true';
          try {
            var opened = await open(b, prepContent);
            if (!opened || generation !== prepGeneration || !scId || st.dataset.completed === 'true') {
              return;
            }
            if (Alpine.store('selectedCourse').ybm_lesson_id !== lessonId || Alpine.store('myClassContext').company_code !== companyCode) {
              return;
            }
            // 목적: 콘텐츠 열람 상태 저장 | API: prep-save | 갱신: 예습 카운트·완료 표시

            var response = await createApiClient().post(apiPaths.set_class_et_update, new URLSearchParams({
              company_code: companyCode,
              lesson_id: lessonId,
              sc_id: scId,
              parameters: prepFields[id],
              class_et: 'y'
            }), {
              headers: {
                'X-Requested-With': 'XMLHttpRequest'
              }
            });
            if (generation !== prepGeneration) {
              return;
            }
            if (!response.data || String(response.data.code) !== '200' || response.data.message !== 'OK') {
              throw apiError(response.data, '예습 상태 저장이 원활하지 않습니다. 잠시 후 다시 시도해 주세요.');
            }
            await loadPrepStatus(scId, generation);
            if (generation === prepGeneration && st.dataset.completed === 'true') {
              st.dispatchEvent(new CustomEvent('ybm:prep-completed', {
                detail: function () { return generation === prepGeneration; }
              }));
            }
          } catch (error) {
            logClientError('오늘의 예습 완료 상태 저장', error);
            if (generation === prepGeneration && isSaveUnclear(error)) {
              try {
                await loadPrepStatus(scId, generation);
                if (generation === prepGeneration && st.dataset.completed === 'true') {
                  return;
                }
              } catch (lookupError) {
                logClientError('오늘의 예습 완료 상태 재조회', lookupError);
              }
            }
            if (generation === prepGeneration) {
              showDialog({
                title: '예습 상태',
                msg: isSaveUnclear(error) ? '네트워크 연결을 확인해 주세요.' : userErrorMsg(error) || serviceErrorMsg('잠시 후 다시 시도해 주세요.'),
                buttons: [{
                  text: '확인'
                }]
              });
            }
          } finally {
            st.dataset.saving = 'false';
          }
        });
      });

      var all = st.querySelector('.classroom-step-popup .classroom-hero-preview');
      if (all) {
        all.addEventListener('click', function (e) {
          e.stopPropagation();
          if (window.openLessonSheet) {
            window.openLessonSheet(st);
          }
        });
      }

      var hist = st.querySelector('#aiHistorySheetTrigger');
      if (hist) {
        hist.id = 's3AiHist';

        hist.addEventListener('click', function (e) {
          e.stopPropagation();
          window.openTodayAi(hist, prepContent, 'result');
        });
      }
    });

    async function loadPrepStatus(scId, generation, deferRender = false, share = false) {
      // 목적: 선택 수업 열람 상태 조회 | API: info | 갱신: 예습 카운트·완료 표시

      var companyCode = Alpine.store('myClassContext').company_code;
      var response;
      if (share) {
        response = await requestScheduleDetail(companyCode, scId);
      } else {
        response = await createApiClient().get(apiPaths.get_myclass_schedule_info, {
          params: {
            api: apiPaths.get_myclass_schedule_info,
            company_code: companyCode,
            sc_id: scId
          },
          signal: prepController.signal
        });
      }
      if (generation !== prepGeneration) {
        return;
      }

      var detail = rows(response.data)[0];
      if (!detail || String(detail.sc_id) !== String(scId)) {
        throw withApiContext(new Error('예습 수업 정보를 확인할 수 없습니다.'), response.data);
      }
      steps.forEach(function (st) {
        if (String(detail[prepFields[st.dataset.stepId]] || 'N').toUpperCase() === 'Y') {
          st.dataset.completed = 'true';
        } else {
          st.dataset.completed = 'false';
        }
        if (!deferRender && st.dataset.completed === 'true') {
          st.dataset.active = 'false';
        }
      });
      prepStatusReady = true;
      if (!deferRender) {
        progress();
        refresh();
      }
    }

    async function applyPrep(force, background = false) {
      if (window.YBMP.shell && window.YBMP.shell.state.screen !== 'classroom') {
        if (force) {
          prepKey = '';
        }
        return;
      }
      if (!window.Alpine || !Alpine.store('selectedCourse')) {
        return;
      }

      var selected = Alpine.store('selectedCourse');
      var context = Alpine.store('myClassContext');

      var lesson;
      if (selected.mode === 'ing') {
        lesson = selected.ybm_lesson_id;
      } else {
        lesson = null;
      }
      var company = context.company_code;

      var today = koreaToday();

      var key;
      if (lesson) {
        key = company + ':' + lesson + ':' + today;
      } else {
        key = '';
      }
      if (!force && key && key === prepKey) {
        return;
      }
      // 같은 강좌로 복귀할 때는 재조회 결과가 모일 때까지 예습 화면을 유지한다.
      var preserve = background && !!key && key === prepKey && prepAvailabilityReady && (!prepScId || prepStatusReady);
      var previousScId = prepScId;
      prepKey = key;
      if (!preserve) {
      }

      var generation = ++prepGeneration;
      if (!preserve) {
        prepMessageKey = '';
        prepContent = null;
      }
      if (prepController) {
        prepController.abort();
      }
      prepController = new AbortController();
      if (!preserve) {
        prepReady = false;
        prepAvailabilityReady = false;
        prepScId = '';
        prepStatusReady = false;
        hasTodayLesson = null;
        steps.forEach(function (st) {
          st.hidden = true;
          st.dataset.completed = 'false';
          st.dataset.active = 'false';
        });
        prepStatus.replaceChildren();
        prepStatus.hidden = false;
        // 강좌 목록 조회가 끝나기 전에는 선택 안내 대신 로딩 안내를 표시한다.

        var activeCourses = Alpine.store('activeCourses');

        var prepLoading = !!lesson || !activeCourses || !activeCourses.loaded;
        if (prepLoading) {
          prepStatus.textContent = '학습 콘텐츠를 불러오는 중입니다.';
        } else {
          prepStatus.textContent = '';
        }
        block.setAttribute('aria-busy', String(prepLoading));
        progress();
        refresh();
      }
      if (!lesson) {
        return;
      }
      var client = createApiClient();
      var signal = prepController.signal;
      var available = {lesson: null, review: null, ai: null};
      var infoReady = false;
      var booksReady = false;
      var expanded = preserve;
      var pending = new Set(['info', 'books', 'schedule']);
      var errors = new Map();

      var prepRenderFrame = null;

      function renderPrep() {
        if (generation !== prepGeneration || prepRenderFrame !== null || (preserve && pending.size)) {
          return;
        }
        prepRenderFrame = requestAnimationFrame(function () {
          prepRenderFrame = null;
          if (generation === prepGeneration) {
            updatePrep();
          }
        });
      }

      function updatePrep() {
        if (generation !== prepGeneration) {
          return;
        }
        if (preserve && (!prepStatusReady || !prepScId)) {
          steps.forEach(function (step) {
            step.dataset.completed = 'false';
          });
        }
        prepReady = infoReady || booksReady;
        prepAvailabilityReady = infoReady && booksReady;
        steps.forEach(function (st) {
          st.hidden = available[st.dataset.stepId] !== true;
          st.dataset.ready = String(infoReady && !st.hidden && (!prepScId || prepStatusReady));
          st.querySelectorAll('.classroom-popup-go').forEach(function (button) {
            button.disabled = st.dataset.ready !== 'true';
          });
        });
        var visible = steps.filter(function (st) { return !st.hidden; });
        if (!expanded && visible.length && infoReady && (booksReady || errors.has('books'))) {
          visible[0].dataset.active = 'true';
          expanded = true;
        }
        block.classList.toggle('s3-prep-one', visible.length === 1);
        block.setAttribute('aria-busy', String(pending.size > 0));
        prepStatus.replaceChildren();
        if (!errors.size && !prepAvailabilityReady) {
          if (visible.length) {
            prepStatus.textContent = '나머지 학습 콘텐츠를 확인하고 있습니다.';
          } else {
            prepStatus.textContent = '학습 콘텐츠를 불러오는 중입니다.';
          }
        } else if (!errors.size && !visible.length) {
          prepStatus.textContent = '이 강좌에서 제공하는 학습 콘텐츠가 없습니다.';
        } else if (!errors.size && prepScId && !prepStatusReady) {
          prepStatus.textContent = '예습 상태를 확인하고 있습니다.';
        }
        prepStatus.hidden = !prepStatus.textContent;
        progress();
        refresh();
      }

      async function runPrepRequest(name, operation, message) {
        try {
          await operation();
        } catch (error) {
          logClientError('오늘의 예습 데이터 조회', error);
          if (generation !== prepGeneration || isCanceled(error)) {
            return;
          }
          userErrorMsg(error);
          if (message) {
            errors.set(name, userErrorMsg(error) || message);
          }
        } finally {
          if (generation === prepGeneration) {
            pending.delete(name);
            renderPrep();
          }
        }
      }

      // Each response updates its own content; slow unrelated requests do not block it.
      await Promise.all([
        runPrepRequest('info', async function () {
          var response = await requestClassInfo(company, lesson);
          if (generation !== prepGeneration) {
            return;
          }
          var info = rows(response.data)[0];
          if (!info) {
            throw withApiContext(new Error('강좌 기본 정보가 없습니다.'), response.data);
          }
          prepContent = {info: info, lesson: lesson, company: company};
          infoReady = true;
          available.review = info.pre_lesson_code != null && String(info.pre_lesson_code).trim() !== '';
          available.ai = Number.isInteger(Number(info.pre_lesson_code)) && Number(info.pre_lesson_code) > 0;
        }, serviceErrorMsg('다시 조회해 주세요.')),
        runPrepRequest('books', async function () {
          var response = await client.get(apiPaths.get_bookpage_list, {
            params: {
              api: apiPaths.get_bookpage_list,
              company_code: company,
              lesson_id: lesson
            },
            signal: signal
          });
          if (generation !== prepGeneration) {
            return;
          }
          var books = response.data;
          if (!books || books.message !== 'OK' || String(books.code) !== '200' || books.data !== null && !Array.isArray(books.data)) {
            throw withApiContext(new Error('교재 목록 응답 형식을 확인해 주세요.'), response.data);
          }
          booksReady = true;
          available.lesson = Array.isArray(books.data) && books.data.length > 0;
        }, serviceErrorMsg('다른 학습 콘텐츠는 이용할 수 있습니다.')),
        runPrepRequest('schedule', async function () {
          prepScId = '';
          var response = await requestSchedule(company, lesson);
          if (generation !== prepGeneration) {
            return;
          }
          hasTodayLesson = window.hasLessonToday(response.data);
          var today = koreaToday();
          var schedule = rows(response.data).filter(function (row) {
            return Number(row.sc_id) > 0 && row.startday.slice(0, 10) === today && !/^[4567]$/.test(String(row.present));
          }).sort(function (a, b) {
            return a.startday.localeCompare(b.startday);
          })[0];
          if (schedule) {
            prepScId = String(schedule.sc_id);
          }
          if (prepScId !== previousScId) {
            prepStatusReady = false;
          }
          if (!hasTodayLesson && (!preserve || !noClassMessage)) {
            noClassMessage = noClassMessages[Math.floor(Math.random() * noClassMessages.length)];
          }
          if (prepScId) {
            await loadPrepStatus(prepScId, generation, preserve, true);
          }
        }, serviceErrorMsg('다시 조회해 주세요.'))
      ]);
      if (generation === prepGeneration && errors.size) {
        showDialog({
          title: '안내',
          msg: errors.values().next().value,
          isCurrent: () => generation === prepGeneration,
          buttons: [
            { text: '닫기', ghost: true },
            { text: '재조회', fn: () => applyPrep(true) }
          ]
        });
      }
    }

    document.addEventListener('ybm:selected-course', function () {
      applyPrep(false);
    });

    document.addEventListener('ybm:shellchange', function (e) {
      if (e.detail.screen === 'classroom') {
        applyPrep(false);
      }
    });

    document.addEventListener('ybm:coursesloaded', function (event) {
      var background = !!(event.detail && event.detail.refresh);
      applyPrep(background, background);
    });

    document.addEventListener('ybm:makeup-saved', function () {
      applyPrep(true);
    });

    document.addEventListener('ybm:routine-saved', function () {
      applyPrep(true);
    });

    window.addEventListener('focus', function () {
      applyPrep(false);
    });
    window.addEventListener('pageshow', function (event) {
      if (event.persisted) {
        applyPrep(false);
      }
    });
    applyPrep(false);
    progress();

    window.addEventListener('resize', draw);

    window.addEventListener('load', refresh);
    refresh();
    if ('ResizeObserver' in window) {
      new ResizeObserver(draw).observe(flow);
    }
    window.s3PrepRefresh = refresh;
  }

  var live = $('#liveCard');
  if (live && !live.querySelector('.s3-char')) {
    live.insertAdjacentHTML('beforeend', '<img class="s3-char" hidden alt="">');
  }
  [].forEach.call(document.querySelectorAll('.course-slide .ai-txt .course'), function (c) {
    var t = c.firstChild;
    if (t && t.nodeType === 3 && t.textContent.trim()) {
      var sp = document.createElement('span');
      sp.className = 's3-cname';
      sp.textContent = t.textContent;
      sp.title = t.textContent.trim();
      c.replaceChild(sp, t);
    }
  });

  var cor = $('#ctaCorrection');
  var rep = $('#tileReport');
  if (cor && rep) {
    rep.parentNode.insertBefore(cor, rep.nextSibling);
    cor.classList.add('s3-cor');
  }
});

// 디자인의 예습 완료 예시는 사용하지 않고 실제 API의 완료 상태를 표시한다.
YBMP.replace(130, '예습 단계 초기 상태', function () {});

/* ==================================================
 * 클래스룸 — 상태·이벤트·초기 조회
 * ================================================== */

/* 실제 수업 루틴 변경. 스케줄(30)이 조회 컨텍스트를 등록한 뒤 실행한다. */

/* mic-test 화면 동작 · YBMP 단계 150 */
YBMP.add(150, '다시 평가 · 수업환경 테스트', function () {
  /* ==================================================
   * 클래스룸 — 상태·이벤트·초기 조회
   * ================================================== */
  'use strict';

  var openOv = openOverlay;
  var closeOv = closeOverlay;

  /* ---------- 다시 평가 ---------- */

  var ve = document.getElementById('veOverlay');
  var veSample = document.getElementById('veSample');
  var veMic = document.getElementById('veMicBtn');
  var veState = document.getElementById('veState');
  var veResult = document.getElementById('veResult');
  var veTimer = null;
  var veKeys = [];

  window.veOpen = function (text, isSentence) {
    clearTimeout(veTimer);
    veMic.classList.remove('recording');
    if (isSentence) {
      veSample.textContent = '“' + text + '”';
    } else {
      veSample.textContent = text;
    }
    veSample.classList.toggle('sentence', !!isSentence);
    if (isSentence) {
      veKeys = ['Timing', 'Word', 'Intonation', 'Stress'];
    } else {
      veKeys = ['Intonation', 'Stress'];
    }
    veState.textContent = '마이크를 눌러 녹음을 시작하세요.';
    veState.classList.remove('rec');
    veRows(null);
    openOv(ve);
  };

  veMic.addEventListener('click', function () {
    if (veMic.classList.contains('recording')) {
      return;
    }
    veRows(null);
    veMic.classList.add('recording');
    veState.textContent = '듣고 있어요…';
    veState.classList.add('rec');
    veTimer = setTimeout(function () {
      veMic.classList.remove('recording');
      veState.classList.remove('rec');
      veState.textContent = '평가가 완료되었어요. 다시 녹음할 수 있어요.';
      veRows(veKeys.map(function () {
        return 30 + Math.round(Math.random() * 14) * 5;
      }));
    }, 2200);
  });
  document.getElementById('veCloseBtn').addEventListener('click', function () {
    clearTimeout(veTimer);
    veMic.classList.remove('recording');
    closeOv(ve);
  });

  ve.addEventListener('click', function (e) {
    if (e.target === ve) {
      clearTimeout(veTimer);
      veMic.classList.remove('recording');
      closeOv(ve);
    }
  });

  /* ---------- 수업환경 테스트 ---------- */

  var env = document.getElementById('envOverlay');
  var meter = document.getElementById('envMeter');
  var meterTimer = null;
  for (var i = 0; i < 22; i++) {
    meter.appendChild(document.createElement('i'));
  }

  var bars = Array.prototype.slice.call(meter.children);
  Array.prototype.forEach.call(env.querySelectorAll('[data-env-tab]'), function (b) {
    b.addEventListener('click', function () {
      envTab(b.getAttribute('data-env-tab'));
    });
  });
  document.getElementById('envCamSel').addEventListener('change', function (e) {
    document.getElementById('envCamName').textContent = e.target.value;
  });

  var play = document.getElementById('envPlayBtn');
  var playT = null;

  play.addEventListener('click', function () {
    var on = !play.classList.contains('playing');
    play.classList.toggle('playing', on);
    var playLabel;
    if (on) {
      playLabel = '재생 중';
    } else {
      playLabel = '테스트 사운드 재생';
    }
    play.querySelector('.env-play-label').textContent = playLabel;
    clearTimeout(playT);
    if (on) {
      playT = setTimeout(function () {
        play.click();
      }, 3000);
    }
  });
  document.getElementById('envCloseBtn').addEventListener('click', envClose);

  env.addEventListener('click', function (e) {
    if (e.target === env) {
      envClose();
    }
  });

  var link = document.getElementById('envTestLink');
  if (link) {
    link.addEventListener('click', function () {
      if (window.openEnvironmentTest) {
        window.openEnvironmentTest();
      }
    });
  }
  document.getElementById('envInfoBtn').addEventListener('click', function () {
    if (window.scDlgOpen) {
      window.scDlgOpen({
        title: '장치 테스트 정보',
        info: true,
        html: true,
        buttons: [{
          text: '확인'
        }],
        msg: '<h4>수업 전 확인해 주세요.</h4><ul><li>카메라와 마이크 접근을 허용해 주세요.</li><li>이어폰(마이크 포함)을 사용하면 더 깨끗하게 들려요.</li><li>조용하고 밝은 곳에서 수업해 주세요.</li></ul>'
      });
    }
  });
  document.getElementById('envGuideBtn').addEventListener('click', function () {
    if (window.scDlgOpen) {
      window.scDlgOpen({
        title: '설정 가이드',
        info: true,
        html: true,
        buttons: [{
          text: '확인'
        }],
        msg: '<h4>카메라가 보이지 않을 때</h4><ul><li>설정 &gt; 앱 &gt; 전화화상 &gt; 카메라 권한을 켜 주세요.</li><li>다른 앱에서 카메라를 사용 중이면 종료해 주세요.</li></ul><h4>소리가 들리지 않을 때</h4><ul><li>기기 볼륨과 무음 모드를 확인해 주세요.</li><li>이어폰 연결 상태를 확인해 주세요.</li></ul>'
      });
    }
  });
  /* ==================================================
   * 환경 테스트 음량계·평가 그래프·장치 탭
   * ================================================== */

  /* ==================== 클래스룸 처리 함수 ==================== */

  /* ---------- 수업환경 테스트 입력 표시 ---------- */
  function meterRun(on) {
    clearInterval(meterTimer);
    if (!on) {
      bars.forEach(function (b) {
        b.style.height = '8px';
      });
      return;
    }

    var t = 0;
    meterTimer = setInterval(function () {
      t += 0.35;

      var amp = (Math.sin(t) + 1.2) / 2.2;
      bars.forEach(function (b, k) {
        b.style.height = Math.max(6, Math.round((Math.sin(t * 2 + k * 0.6) * 0.5 + 0.5) * 56 * amp + Math.random() * 8)) + 'px';
      });
    }, 110);
  }

  /* ---------- 수업환경 테스트 탭 전환 ---------- */
  function envTab(tab) {
    Array.prototype.forEach.call(env.querySelectorAll('[data-env-tab]'), function (b) {
      var on = b.getAttribute('data-env-tab') === tab;
      b.classList.toggle('on', on);
      b.setAttribute('aria-selected', on);
    });
    Array.prototype.forEach.call(env.querySelectorAll('[data-env-pane]'), function (p) {
      p.hidden = p.getAttribute('data-env-pane') !== tab;
    });
    env.querySelector('.env-cam').hidden = tab !== 'video';
    env.querySelector('.env-aud').hidden = tab !== 'audio';
    meterRun(tab === 'audio');
  }

  /* ---------- 발음·억양 평가 결과 표시 ---------- */
  function veRows(vals) {
    veResult.innerHTML = veKeys.map(function (k, i) {
      var v;
      if (vals) {
        v = vals[i];
      } else {
        v = null;
      }
      var scoreClass;
      if (v !== null && v < 50) {
        scoreClass = ' low';
      } else {
        scoreClass = '';
      }
      var emptyClass;
      if (v === null) {
        emptyClass = ' empty';
      } else {
        emptyClass = '';
      }
      var scoreText;
      if (v === null) {
        scoreText = '–';
      } else {
        scoreText = v + '%';
      }
      return '<div class="voice-eval-row"><span class="voice-eval-label">' + k + '</span><span class="voice-eval-track"><span class="voice-eval-fill' + (scoreClass) + '"></span></span><span class="voice-eval-val' + (emptyClass) + '">' + (scoreText) + '</span></div>';
    }).join('');
    if (vals) {
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          Array.prototype.forEach.call(veResult.querySelectorAll('.voice-eval-fill'), function (f, i) {
            f.style.width = vals[i] + '%';
          });
        });
      });
    }
  }

  /* ---------- 수업환경 테스트 열기 ---------- */
  function envOpen() {
    envTab('video');
    openOv(env);
  }

  /* ---------- 수업환경 테스트 닫기 ---------- */
  function envClose() {
    meterRun(false);
    closeOv(env);
  }
});

/* 46 내 강의 정보 : 과정명 옆 ⓘ → 지금 강좌의 수강기간 · 수업 일정 · 수업 방식(전화/화상 · 주 N회 · N분) · 강사 */
</script>



  <!-- 04. 화면 HTML -->



  <main class="scroll-area" id="scrollArea" x-data="myClasses" data-list-mode="ing" style="visibility:hidden" :style="{visibility: loaded ? 'visible' : 'hidden'}" :aria-busy="!loaded" :class="{'is-empty': loaded && !courses.length && !error}">
    <section class="course-empty s3-empty" x-show.important="loaded && !courses.length && !error" x-cloak role="status">
      <img class="s3-c pop" data-k="point" data-character-src="images/wawong-2.webp" alt="">
      <p>수강 중 과정이 없습니다.</p>
    </section>
    <!-- 개인화 인사말 영역 삭제 (2026-09-29) — 튜터·강좌 정보 배너부터 시작 -->
    <!-- 수강중 강좌 스와이프 : 좌우로 넘겨 다른 강좌로 전환, 다음 카드가 살짝 보이고 아래 페이지 표시 -->
    <div class="course-swiper-wrap" x-show="!loaded || courses.length || error">
      <span class="chip course-count" data-size="small" data-tone="brand" x-show="courses.length > 1" x-cloak aria-hidden="true" x-text="(courses.findIndex(function (c) { return c.lesson_id === $store.selectedCourse.lesson_id; }) + 1) + '/' + courses.length"></span>
      <div class="course-pagination" x-show="courses.length > 0" x-cloak aria-hidden="true">
        <template x-for="course in courses" :key="course.key">
          <span :class="{ 'is-active': course.lesson_id === $store.selectedCourse.lesson_id }"></span>
        </template>
      </div>
      <div class="course-swiper" id="courseSwiper" data-api="true" role="region" aria-label="수강중인 강좌">
        <template x-for="(course, index) in $store.activeCourses.courses" :key="course.key">
          <div class="ai-banner course-slide" :data-lesson-id="course.lesson_id" :data-junior="course.isJunior ? '1' : '0'" :aria-label="(index + 1) + ' / ' + $store.activeCourses.courses.length" data-prep="lesson,review,ai">
            <span class="tutor-avatar initials" x-text="course.tutor ? course.tutor.slice(0, 2) : 'YBM'"></span>
            <span class="ai-txt">
              <span class="course" :title="course.name" x-text="course.name"></span>
              <span class="tutor"><span class="when" x-text="[fmtCourseDays(course.days), course.time].filter(Boolean).join(' ')"></span><span class="course-tutor" x-text="course.tutor || '강사 미제공'"></span><button type="button" class="course-info-btn" aria-label="내 강의 정보" title="내 강의 정보"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="square" stroke-linejoin="miter"><circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8v.01"/></svg></button><span class="chip type-chip" :class="lessonTypeClass(course.type)" data-size="small" :data-tone="lessonTypeTone(course.type)">
                <svg x-show="hasVideoType(course.type)" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="7" height="6" rx="1.5"/><path d="M8 5.25 10.6 3.9a.3.3 0 0 1 .4.27v3.66a.3.3 0 0 1-.4.27L8 6.75"/></svg>
                <svg x-show="hasPhoneType(course.type)" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.1 1.5H2.7a1 1 0 0 0-1 1.1c.5 4.3 3.3 7.1 7.6 7.6a1 1 0 0 0 1.1-1V7.9a.6.6 0 0 0-.45-.58l-1.6-.4a.6.6 0 0 0-.56.16l-.8.8A6.2 6.2 0 0 1 4.12 5.04l.8-.8a.6.6 0 0 0 .16-.56l-.4-1.6a.6.6 0 0 0-.58-.45Z"/></svg>
                <span :title="course.type" x-text="lessonTypeLabel(course.type)"></span>
              </span></span>
            </span>
          </div>
        </template>
      </div>

    </div>
    <section class="live-card" id="liveCard" data-api="true" x-data="liveClass" :aria-busy="loading" x-show="!$store.activeCourses.loaded || $store.activeCourses.courses.length || $store.activeCourses.error">
      <div class="live-actions">
        <button type="button" class="live-act" id="attOpenBtn" aria-label="출석현황"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="overflow:visible;"><circle cx="12" cy="7" r="4.3"/><path d="M21 21v-2a6.5 6.5 0 0 0-6.5-6.5h-5A6.5 6.5 0 0 0 3 19v2"/><path d="M16.5 8.3 18.7 10.8 24.5 3.3"/></svg></button>
        <button type="button" class="live-act" id="liveCalBtn" aria-label="일정 보기"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="16" rx="3"/><path d="M8 2.5v4M16 2.5v4M3 9.5h18"/></svg></button>
      </div>
      <span class="chip lesson-when" data-size="base" data-tone="brand" id="liveWhen" x-text="badgeTime" x-show="badgeTime"></span>
      <div class="s3-lrow">
        <p class="lesson-meta"><span class="lesson-num" id="liveLessonNum" x-text="number"></span></p>
        <h2 class="lesson" id="liveLessonTitle" :title="title" x-text="title">수업 정보를 불러오는 중입니다.</h2>
      </div>
      <!-- 입장 가능 시간부터 수업 시작 전까지 버튼에 남은 시간을 표시한다. -->
      <button type="button" class="enter-btn" :class="entryButtonClass" :data-character="entryCharacter" id="enterClassBtn" aria-live="polite" @click="enter" :disabled="loading || entering || (!ready && !retryNeeded)">
        <span class="enter-btn-wait" x-show="!ready">
          <svg class="clock-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
          <span class="enter-btn-label" x-text="waitLabel">불러오는 중</span>
          <span class="enter-btn-time num" id="timeDisplay" x-text="countdown" x-show="countdown"></span>
        </span>
        <span class="enter-btn-go" x-show="ready" x-cloak>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 7l-7 5 7 5V7z"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
          강의실 입장하기<span class="enter-go-time num" id="enterGoTime" :hidden="!entryCountdown" x-text="entryCountdown"></span>
        </span>
      </button>
      <template x-teleport="body">
        <div id="prepNoticeOverlay" class="popup-overlay" :class="{ open: prepNoticeOpen }" x-show="prepNoticeOpen" x-cloak
             role="dialog" aria-modal="true" aria-labelledby="prepNoticeTitle" @keydown.escape.stop="closePrepNotice()">
          <div class="popup-backdrop" @click="closePrepNotice()"></div>
          <div class="popup-card">
            <div class="chip urgency-chip" data-size="base" data-tone="danger" x-show="prepCountdown">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg><span>수업 시작까지 <span class="num" x-text="prepCountdown"></span></span>
            </div>
            <div class="popup-icon-wrap s3-ci"><img class="s3-c" data-character-src="images/wawong-12.webp" loading="lazy" alt=""></div>
            <h2 id="prepNoticeTitle">수업 전 5분 예습,<br>자신감 UP!</h2>
            <div class="popup-actions">
              <button type="button" class="btn" data-variant="primary" id="prepNoticeStart" @click="closePrepNotice(); document.getElementById('prepBlock').scrollIntoView({ block: 'start' })">예습 시작하기<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></button>
              <button type="button" class="btn popup-skip-link" data-variant="link" x-show="ready" @click="closePrepNotice(); enter()">바로 수업 입장하기</button>
            </div>
          </div>
        </div>
      </template>
      <!-- 기획서 26P: 기존 enter-toast 디자인을 사용하는 하단 수업 상태 안내 -->
      <template x-teleport="body">
        <button type="button" class="enter-toast show" id="classEntryToast" x-show="showEntryToast" x-cloak
          x-transition:enter="entry-toast-transition"
          x-transition:enter-start="entry-toast-hidden"
          x-transition:enter-end="entry-toast-visible"
          @scroll.document.capture="if ($event.target.id === 'scrollArea' && showEntryToast) entryToastDismissed = true"
          @mouseenter="pauseEntryToast('entryToastHovered')"
          @mouseleave="resumeEntryToast('entryToastHovered')"
          @pointerdown="startToastSwipe($event)"
          @pointermove="moveToastSwipe($event)"
          @pointerup.window="endToastSwipe($event)"
          @pointercancel.window="endToastSwipe($event)"
          @focusin="pauseEntryToast('entryToastFocused')"
          @focusout="if (!$el.contains($event.relatedTarget)) resumeEntryToast('entryToastFocused')"
          @click="tapEntryToast" :style="entryToastStyle"

          :aria-label="entryToastTitle + ' ' + entryToastGuide + ' ' + entryToastTime">
          <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="position:absolute; right:16px; top:50%; transform:translateY(-50%); width:20px; height:20px;"><path d="m9 5 7 7-7 7"/></svg>
          <span style="display:block; font-weight:700;" x-text="entryToastTitle"></span>
          <span style="display:block; margin-top:4px;" x-show="entryToastGuide" x-text="entryToastGuide"></span>
          <span style="display:block; margin-top:4px;" x-text="entryToastTime"></span>
        </button>
      </template>
      <button type="button" class="btn env-link" data-variant="link" id="envTestLink">수업환경 테스트</button>
    </section>

    <section class="timeline" x-show="!loaded || courses.length || error">
      <!-- 예습 로드맵 : 교재 → 사전 학습 → AI 학습 (강좌별 노출 단계는 .course-slide[data-prep]) -->
      <section class="classroom-block" id="prepBlock">
      <div class="classroom-diagram">
        <div class="classroom-prep-head">
          <h2 class="classroom-block-title">학습 전에 미리 예습해 보아요.</h2>
          <span class="chip classroom-prep-progress" data-size="small" data-tone="brand" id="s3PrepProgress">0/3</span>
        </div>
        <div class="classroom-prep-encourage" id="prepEncourage">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 11v8a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-7a1 1 0 0 1 1-1h3Zm0 0 3.6-7.3a2 2 0 0 1 2.7-.9c.9.5 1.3 1.6.9 2.5L13 9h5.5a2 2 0 0 1 1.9 2.7l-2.4 6.5a2 2 0 0 1-1.9 1.3H9a2 2 0 0 1-2-2v-6Z"/></svg>
          <p id="prepEncourageText">수업의 몰입도를 높이는 스마트한 습관! 교재와 예습, AI 대화로 오늘의 클래스를 가볍게 예열해 보세요.</p>
        </div>
        <div class="classroom-flow" id="flow">
          <svg class="link" viewBox="0 0 326 478" preserveAspectRatio="none">
            <path d=""/>
          </svg>

          <!-- 오늘의 Lesson (항상 중앙, 첫 화면엔 팝업이 닫혀 있음) -->
          <div class="classroom-step" data-step-id="lesson" data-align="left" data-active="true" data-completed="false">
            <button class="classroom-step-marker" type="button" aria-label="오늘의 Lesson 닫기">
              <svg class="classroom-marker-ring" viewBox="0 0 100 100" aria-hidden="true">
                <circle class="ring-idle" cx="50" cy="50" r="47"/>
                <circle class="ring-outer" cx="50" cy="50" r="47"/>
                <circle class="ring-inner" cx="50" cy="50" r="42"/>
              </svg>
              <img data-character-src="images/wawong-13.webp" alt="">
            </button>
            <div class="classroom-step-popup">
              <span class="classroom-popup-tail" aria-hidden="true"></span>
              <p class="classroom-unit-current">오늘의 교재</p>
              <button type="button" class="classroom-popup-go">교재 보기</button>
              <button type="button" class="classroom-hero-preview">전체 보기</button>
            </div>
            <button type="button" class="classroom-step-title-chip" aria-label="오늘의 교재 열기">오늘의 교재</button>
            <button type="button" class="classroom-step-done-chip" aria-label="교재보기 완료 — 다시 열기"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>교재보기 완료</button>
          </div>

          <!-- 내용 익히기 (항상 오른쪽) -->
          <div class="classroom-step" data-step-id="review" data-align="right" data-active="false" data-completed="false">
            <button class="classroom-step-marker" type="button" aria-label="내용 익히기 닫기">
              <svg class="classroom-marker-ring" viewBox="0 0 100 100" aria-hidden="true">
                <circle class="ring-idle" cx="50" cy="50" r="47"/>
                <circle class="ring-outer" cx="50" cy="50" r="47"/>
                <circle class="ring-inner" cx="50" cy="50" r="42"/>
              </svg>
              <img data-character-src="images/wawong-14.webp" alt="">
            </button>
            <div class="classroom-step-popup">
              <span class="classroom-popup-tail" aria-hidden="true"></span>
              <p class="classroom-unit-current">오늘의 사전 학습</p>
              <button type="button" class="classroom-popup-go">바로가기</button>
              <button type="button" class="classroom-hero-preview">전체 보기</button>
            </div>
            <button type="button" class="classroom-step-title-chip" aria-label="오늘의 사전 학습 열기">오늘의 사전 학습</button>
            <button type="button" class="classroom-step-done-chip" aria-label="사전 학습 완료 — 다시 열기"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>사전 학습 완료</button>
          </div>

          <!-- AI로 말해보기 (항상 왼쪽) -->
          <div class="classroom-step" data-step-id="ai" data-align="left" data-active="false" data-completed="false">
            <button class="classroom-step-marker" type="button" aria-label="AI로 말해보기 닫기">
              <svg class="classroom-marker-ring" viewBox="0 0 100 100" aria-hidden="true">
                <circle class="ring-idle" cx="50" cy="50" r="47"/>
                <circle class="ring-outer" cx="50" cy="50" r="47"/>
                <circle class="ring-inner" cx="50" cy="50" r="42"/>
              </svg>
              <img data-character-src="images/wawong-18.webp" alt="">
            </button>
            <div class="classroom-step-popup">
              <span class="classroom-popup-tail" aria-hidden="true"></span>
              <p class="classroom-unit-current">오늘의 AI 학습</p>
              <button type="button" class="classroom-popup-go">바로가기</button>
              <div class="classroom-popup-links">
                <button type="button" class="classroom-hero-preview">전체 보기</button>
                <button type="button" class="classroom-hero-preview" id="aiHistorySheetTrigger">히스토리 보기</button>
              </div>
            </div>
            <button type="button" class="classroom-step-title-chip" aria-label="오늘의 AI 학습 열기">오늘의 AI 학습</button>
            <button type="button" class="classroom-step-done-chip" aria-label="AI 학습 완료 — 다시 열기"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>AI 학습 완료</button>
          </div>
        </div>
      </div>
    </section>

      <div class="classroom-side">
      <!-- 수업리뷰 : 강조 한 단어 + 메타 + 흰 인용 행 -->
      <button type="button" class="home-card home-pink" id="tileReview" data-api="true">
        <span class="home-card-top">
          <span>
            <span class="chip home-chip" data-size="small" data-tone="brand" x-text="$store.classReviews.list.length ? '최근 수업 · ' + formatShortDate($store.classReviews.list[0].date) : '수업 리뷰'"></span>
            <span class="home-title">지난 수업, <em>다시</em> 확인해 볼까요?</span>
            <span class="home-meta" x-text="($store.classReviews.detail ? '발음 확인 ' + $store.classReviews.pronunciation.length + ' · 교정 문장 ' + $store.classReviews.grammar.length : '수업 리뷰 확인')"></span>
          </span>
          <span class="home-art"><svg viewBox="0 0 84 84" fill="none">
            <rect x="10" y="12" width="50" height="38" rx="12" fill="#fff"/>
            <path d="M18 50 L18 61 L29 50 Z" fill="#fff"/>
            <line class="art-line" x1="20" y1="25" x2="46" y2="25" stroke="#24149f" stroke-width="4.5" stroke-linecap="round"/>
            <line x1="20" y1="36" x2="50" y2="36" stroke="#24149f" stroke-width="4.5" stroke-linecap="round" opacity=".35"/>
            <g class="art-pen"><path d="M46 64 L64 46 L72 54 L54 72 Z" fill="#FF9AA8"/>
            <path d="M64 46 L72 54 L77 49 L69 41 Z" fill="#F26B80"/>
            <path d="M46 64 L42 72 L50 68 Z" fill="#E7DCD3"/></g>
          </svg></span>
        </span>
        <span class="home-inner">
          <span class="home-inner-txt" x-text="$store.classReviews.detail ? plainText($store.classReviews.detail.comment) || '수업 리뷰를 확인해 보세요.' : '수업 리뷰를 확인해 보세요.'"></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
        </span>
      </button>
      <!-- QA#8 주니어 첨삭 : 수업 후(After) 영역, 주니어 과정에서만 노출 -->
      <a class="home-row correction-row" id="ctaCorrection" href="https://m.my.ybmclass.com/classroom/pop_lecture_class_phone_engFix_list.asp" hidden>
        <span class="home-row-ic"><svg viewBox="0 0 40 40" fill="none"><rect x="7" y="6" width="22" height="28" rx="4" fill="#DDE6FB"/><path d="M12 14h12M12 19h9M12 24h6" stroke="#8FB0F2" stroke-width="2.2" stroke-linecap="round"/><g class="icon-pen"><path d="M21 31l11-11 3.5 3.5-11 11H21z" fill="#FFD24A"/><path d="M32 20l2-2 3.5 3.5-2 2z" fill="#24149f"/></g></svg></span>
        <span class="home-row-txt"><span class="name">주니어 첨삭</span></span>
        <svg class="correction-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
      </a>

      <!-- Class Report -->
      <button type="button" class="home-card home-blue" id="tileReport" data-api="true" x-show="$store.classReports.list.length || $store.classReports.error" x-cloak>
        <span class="home-card-top">
          <span>
            <span class="chip home-chip" data-size="small" data-tone="brand" x-text="'월말 리포트' + ($store.classReports.cardPeriod ? ' · ' + $store.classReports.cardPeriod : '')"></span>
            <span class="home-title">이번 달 리포트가 <em>도착</em>했어요.</span>
            <span class="home-meta" x-text="'평가 결과를 확인해 보세요.'"></span>
          </span>
          <span class="home-art"><svg viewBox="0 0 84 84" fill="none">
            <line x1="14" y1="66" x2="70" y2="66" stroke="#C9D6F2" stroke-width="3" stroke-linecap="round"/>
            <rect class="art-bar" x="18" y="42" width="13" height="24" rx="4" fill="#B7C9F4"/>
            <rect class="art-bar b2" x="36" y="30" width="13" height="36" rx="4" fill="#8FB0F2"/>
            <rect class="art-bar b3" x="54" y="16" width="13" height="50" rx="4" fill="#24149f"/>
          </svg></span>
        </span>
        <span class="home-inner">
          <span class="home-inner-txt" x-text="$store.classReports.list.length ? $store.classReports.list[0].start + ' ~ ' + $store.classReports.list[0].end : ''"></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
        </span>
      </button>

      <div class="home-grid">
        <!-- 질문하기 -->
        <button type="button" class="home-card home-white home-sm" id="ctaAskQuestion">
          <span class="home-sm-title">수업 내용이<br>궁금하다면?</span>
          <span class="home-sm-art"><svg viewBox="0 0 64 64" fill="none">
            <g class="art-q"><rect x="4" y="8" width="38" height="30" rx="12" fill="#24149f"/>
            <path d="M12 36 L12 45 L21 36 Z" fill="#24149f"/>
            <text x="23" y="30" text-anchor="middle" font-family="Plus Jakarta Sans,Pretendard Variable,sans-serif" font-size="19" font-weight="800" fill="#fff">Q</text></g>
            <rect x="30" y="26" width="30" height="24" rx="10" fill="#FFD24A"/>
            <path d="M52 48 L54 56 L45 49 Z" fill="#FFD24A"/>
            <circle class="icon-dot" cx="39" cy="38" r="2.2" fill="#fff"/><circle class="icon-dot d2" cx="45" cy="38" r="2.2" fill="#fff"/><circle class="icon-dot d3" cx="51" cy="38" r="2.2" fill="#fff"/>
          </svg></span>
        </button>

        <!-- 만족도 평가 : 두 가지 선택지로 바로 참여 -->
        <button type="button" class="home-card home-white home-sm home-sat" id="ctaSatisfaction" aria-label="수업 만족도 평가하기">
          <span class="home-sm-title">수업은<br>만족스러웠나요?</span>
          <span class="home-faces">
            <span class="home-face">
              <svg viewBox="0 0 48 48"><circle cx="24" cy="24" r="21" fill="#FFD24A"/><path d="M16 20q2-3 4 0M28 20q2-3 4 0" stroke="#5B3A12" stroke-width="2.4" fill="none" stroke-linecap="round"/><path d="M14 27q10 12 20 0z" fill="#E4475B"/><circle cx="13" cy="27" r="3" fill="#FFB38A" opacity=".7"/><circle cx="35" cy="27" r="3" fill="#FFB38A" opacity=".7"/></svg>
              만족해요
            </span>
            <span class="home-face home-face-alt">
              <svg viewBox="0 0 48 48"><circle cx="24" cy="24" r="21" fill="#FFD24A"/><circle cx="18" cy="21" r="3.6" fill="#5B3A12"/><circle cx="30" cy="21" r="3.6" fill="#5B3A12"/><circle cx="19" cy="20" r="1.2" fill="#fff"/><circle cx="31" cy="20" r="1.2" fill="#fff"/><path d="M19 33q5-4 10 0" stroke="#5B3A12" stroke-width="2.4" fill="none" stroke-linecap="round"/></svg>
              아쉬웠어요
            </span>
          </span>
        </button>
      </div>
      </div><!-- /.classroom-side -->
    </section>
  </main>

<?php require __DIR__ . '/../../app_common/common/footer.php'; ?>
