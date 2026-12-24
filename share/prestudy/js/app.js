(function () {
  'use strict';

  var lesson = window.LESSON_DATA;
  var app = document.getElementById('app');
  var stages = ['단어', '문장', '말하기', '짝 맞추기'];
  var storageKey = 'vocab-up-designer-progress';
  var defaults = {
    screen: 'intro', stage: 0, completed: [], wordIndex: 0, revealed: [],
    sentenceIndex: 0, sentenceCompleted: [], answer: '', speakingIndex: 0,
    speakingDone: false, matched: [], matchOrder: [], matchSelected: null
  };
  // 기본값을 매번 새로 복사 (배열을 같이 쓰면 학습 중 push가 기본값까지 바꿔서, '다시 학습하기'가 초기화되지 않던 문제 방지)
  function freshState() { return JSON.parse(JSON.stringify(defaults)); }
  var state = loadState();

  function loadState() {
    try { return Object.assign(freshState(), JSON.parse(localStorage.getItem(storageKey)) || {}); }
    catch (error) { return freshState(); }
  }
  function save() {
    try { localStorage.setItem(storageKey, JSON.stringify(state)); }
    catch (error) { /* 로컬 저장이 제한된 브라우저에서도 학습은 계속 진행됩니다. */ }
  }
  function set(patch) {
    // 다른 단계로 옮기거나 나갈 때, 지금 단계를 끝까지 다 했다면 '○○ 학습 완료'를 누르지 않았어도 완료로 기록
    if (state.screen === 'lesson' && state.stage < stages.length && (('stage' in patch && patch.stage !== state.stage) || patch.screen === 'intro')) markStageIfFull(state.stage);
    // 복습 중 말하기에 들어올 때는 '말하기 전' 상태로 (칭찬은 이번에 다시 말했을 때만, 그 전엔 '한 번 더 말해봐도 좋아요.')
    if (patch.stage === 2 && state.stage !== 2 && state.completed.indexOf(2) !== -1) patch.speakingDone = false;
    Object.assign(state, patch); save(); render();
  }
  function markStageIfFull(i) {
    var p = stageProgress(i);
    if (p.current >= p.total && state.completed.indexOf(i) === -1) { state.completed.push(i); state.completed.sort(); }
  }
  function escapeHtml(value) {
    return String(value == null ? '' : value).replace(/[&<>'"]/g, function (char) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[char];
    });
  }
  /* ===== 테마: 휴대폰·PC의 다크 모드 설정을 그대로 따름 (<html data-theme="dark">) ===== */
  var darkQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  function applySystemTheme() {
    if (darkQuery && darkQuery.matches) document.documentElement.setAttribute('data-theme', 'dark');
    else document.documentElement.removeAttribute('data-theme');
  }
  applySystemTheme();
  if (darkQuery) {
    // 사용 중에 기기 설정을 바꿔도 바로 반영
    if (darkQuery.addEventListener) darkQuery.addEventListener('change', applySystemTheme);
    else if (darkQuery.addListener) darkQuery.addListener(applySystemTheme);
  }

  function speak(text, onEnd) {
    var called = false;
    var finish = function () { if (!called) { called = true; if (onEnd) onEnd(); } };
    if (window.speechSynthesis && window.SpeechSynthesisUtterance) {
      window.speechSynthesis.cancel();
      var voice = new SpeechSynthesisUtterance(text); voice.lang = 'en-US'; voice.rate = 0.9;
      voice.onend = voice.onerror = finish;
      window.speechSynthesis.speak(voice);
    } else {
      finish();
    }
    return finish;
  }
  /* 단계 마치기 (단계는 언제든 자유롭게 오갈 수 있음)
     - 다음은 항상 순서대로(단어 → 문장 → 말하기 → 짝 맞추기). 이미 마친 단계라도 건너뛰지 않음
     - 이번에 마치면서 4단계가 처음으로 모두 끝나면 완료 화면
     - 이미 다 마친 뒤 복습 중이라면 마지막 단계(짝 맞추기)를 마칠 때 완료 화면
     - 마지막 단계를 마쳤는데 아직 덜 한 단계가 있으면 그 단계로 */
  function finishesAll(index) {
    var others = [0, 1, 2, 3].filter(function (i) { return i !== index && state.completed.indexOf(i) !== -1; }).length === stages.length - 1;
    var wasDone = state.completed.indexOf(index) !== -1;
    return others && (!wasDone || index === stages.length - 1);
  }
  // 단계 마지막 버튼 이름: 이 버튼이 전체를 끝내면 '학습 완료', 아니면 '○○ 학습 완료'
  function doneLabel(index) {
    return finishesAll(index) ? '학습 완료' : ['단어', '문장', '말하기', '짝 맞추기'][index] + ' 학습 완료';
  }
  function completeStage(index) {
    var finish = finishesAll(index);
    if (state.completed.indexOf(index) === -1) state.completed.push(index);
    state.completed.sort();
    if (finish) { state.stage = stages.length; save(); render(); return; }
    if (index < stages.length - 1) state.stage = index + 1;
    else state.stage = [0, 1, 2, 3].filter(function (i) { return state.completed.indexOf(i) === -1; })[0];
    if (state.stage === 2 && state.completed.indexOf(2) !== -1) state.speakingDone = false;   // 복습 중 말하기는 '말하기 전' 상태로
    save(); render();
  }
  function allDone() { return state.completed.length === stages.length; }
  function stageDone(i) { return state.completed.indexOf(i) !== -1; }

  function shuffle(length) {
    var result = Array.from({ length: length }, function (_, i) { return i; });
    for (var i = result.length - 1; i > 0; i -= 1) {
      var j = Math.floor(Math.random() * (i + 1)); var temp = result[i]; result[i] = result[j]; result[j] = temp;
    }
    return result;
  }

  // 한 번이라도 학습을 진행했는지 (이어서 학습하기 + 안내 문구)
  function hasProgress() {
    return state.completed.length > 0 || state.revealed.length > 0 || state.sentenceCompleted.length > 0 || state.speakingIndex > 0 || state.speakingDone || state.matched.length > 0;
  }
  /* 인트로 와옹이: 빨간펜 (18_와옹_빨간펜_1 원본 그대로) */
  function introWaongHtml() {
    return '<div class="waong wv"><div class="wv-body"><img class="w-main" src="images/waong3d/intro-pen-base@2x.webp" srcset="images/waong3d/intro-pen-base@1x.webp 1x, images/waong3d/intro-pen-base@2x.webp 2x, images/waong3d/intro-pen-base.webp 3x" alt="" style="left:0;top:0;width:100%"></div></div>';
  }
  function renderIntro() {
    app.innerHTML = `
      <section class="intro-page" aria-labelledby="intro-title">
        <button id="closeWindow" class="icon-button intro-close" type="button" aria-label="학습 창 닫기" title="학습 창 닫기"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
        <div class="intro-card">
          <span class="eyebrow">${escapeHtml(lesson.courseName)}</span>
          <h1 id="intro-title">${escapeHtml(lesson.subtitle)}</h1>
          <p class="intro-description">단어를 듣고 문장에서 확인한 다음,<br>직접 말하고 짝을 맞추며 기억을 완성합니다.</p>
          <div class="start-wrap">
            <button id="start" class="start-button" type="button">${allDone() ? '복습하기' : hasProgress() ? '이어서 학습하기' : '학습 시작하기'}</button>
            ${allDone() ? '<p class="resume-tip">모든 학습을 마쳤어요.</p>' : hasProgress() ? '<p class="resume-tip">지난번에 학습한 곳까지 저장해 두었어요.</p>' : ''}
          </div>
        </div>
        <div class="intro-visual" id="introVisual" aria-hidden="true" title="눌러서 다시 보기">
          ${introWaongHtml()}
        </div>
      </section>`;
    document.getElementById('closeWindow').onclick = closeLearningWindow;   // 인트로: 진행 중인 게 없으니 확인 없이 바로 닫기
    document.getElementById('start').onclick = function () {
      // 다 마친 뒤 복습: 완료 기록은 두고 단어 단계부터
      allDone() ? set({ screen: 'lesson', stage: 0, wordIndex: 0, sentenceIndex: 0, speakingIndex: 0, speakingDone: false, answer: '' }) : set({ screen: 'lesson' });
    };
    // 와옹이를 누르면 애니메이션 다시 재생
    var visual = document.getElementById('introVisual');
    visual.onclick = function () {
      visual.classList.add('replay'); void visual.offsetWidth; visual.classList.remove('replay');
    };
  }

  function stageProgress(stage) {
    var total = lesson.words.length;
    var info = [
      { label: '오늘의 단어', current: state.revealed.length },                             // 발음을 들은 단어 수
      { label: '문장 완성', current: state.sentenceCompleted.length },                     // 정답을 맞힌 문장 수
      { label: '문장 말하기', current: state.speakingIndex + (state.speakingDone ? 1 : 0) }, // 말하기를 마친 문장 수
      { label: '단어 짝 맞추기', current: state.matched.length }
    ][Math.min(stage === undefined ? state.stage : stage, 3)];
    info.total = total;
    // 이미 마친 단계(복습 중)는 지금 위치와 상관없이 다 찬 상태로 표시 (말하기·짝 맞추기도 단어·문장처럼 4/4)
    if (stageDone(Math.min(stage === undefined ? state.stage : stage, 3))) info.current = total;
    info.percent = Math.round(info.current / total * 100);
    return info;
  }
  // 순서형 학습: 끝낸 단계와 지금 해야 할 다음 단계까지만 열림
  /* 학습 창 닫기: X는 어느 화면에서든 '학습 창을 닫고 들어오기 전 화면(강의 목록 등)으로' 한 가지 뜻
     - 인트로 X: 진행 중인 게 없어 바로 닫기 / 학습 중 X: 확인 후 닫기 / 완료 화면 '학습 마치기': 바로 닫기
     - 다음에 창을 열면 인트로부터 (이어서 학습하기·복습하기)
     - 실제 창 닫기는 앱이 해야 함: 앱이 window.vocabUpCloseWindow 함수를 넣어 주면 그걸 부름
       (없으면 앱 웹뷰 연동용 메시지를 보내고, 프로토타입에서는 '학습 창이 닫혔어요' 임시 화면을 보여줌) */
  function closeLearningWindow() {
    stopListening(); stopSentenceListening();
    state.screen = 'intro'; state.recording = false; save();   // 다시 열면 인트로부터
    if (typeof window.vocabUpCloseWindow === 'function') { window.vocabUpCloseWindow(); return; }
    try { if (window.ReactNativeWebView) window.ReactNativeWebView.postMessage(JSON.stringify({ type: 'vocab-up:close' })); } catch (e) {}
    try { if (window.webkit && window.webkit.messageHandlers && window.webkit.messageHandlers.vocabUp) window.webkit.messageHandlers.vocabUp.postMessage({ type: 'close' }); } catch (e) {}
    renderClosed();
  }
  /* 프로토타입 전용: 창이 닫힌 상태 표시 */
  function renderClosed() {
    app.innerHTML = `
      <section class="closed-page" aria-labelledby="closedTitle">
        <div class="closed-card">
          <strong id="closedTitle">학습 창이 닫혔어요</strong>
          <p>실제 서비스에서는 학습 창이 닫히고<br>강의 목록 등 들어오기 전 화면으로 돌아가요.</p>
          <button id="reopen" class="primary action-button" type="button">학습 창 다시 열기</button>
          <span class="closed-note">프로토타입 확인용 화면</span>
        </div>
      </section>`;
    document.getElementById('reopen').onclick = function () { render(); };
    document.getElementById('reopen').focus();
  }
  /* 학습 중 나가기: 실수로 나가지 않도록 한 번 확인 (진행은 자동 저장) */
  function confirmExit() {
    if (document.getElementById('exitDialog')) return;
    var opener = document.activeElement;
    var wrap = document.createElement('div');
    wrap.id = 'exitDialog'; wrap.className = 'exit-dialog';
    wrap.innerHTML = '<div class="exit-card" role="alertdialog" aria-modal="true" aria-labelledby="exitTitle" aria-describedby="exitDesc">' +
      '<strong id="exitTitle">학습을 그만할까요?</strong>' +
      '<p id="exitDesc">지금까지 학습한 내용은 저장돼요.<br>다음에 이어서 할 수 있어요.</p>' +
      '<div class="exit-actions"><button type="button" class="secondary action-button" data-exit="stay">계속하기</button><button type="button" class="primary action-button" data-exit="leave">나가기</button></div></div>';
    document.body.appendChild(wrap);
    app.setAttribute('inert', '');   // 뒤 화면은 누르거나 읽히지 않게
    var close = function (leave) {
      app.removeAttribute('inert');
      document.removeEventListener('keydown', onKey, true);
      wrap.classList.add('leaving');
      setTimeout(function () { wrap.remove(); }, 180);
      if (leave) { stopListening(); stopSentenceListening(); closeLearningWindow(); }
      else if (opener && opener.focus) opener.focus();
    };
    var buttons = wrap.querySelectorAll('button');
    var onKey = function (e) {
      if (e.key === 'Escape') { e.preventDefault(); close(false); }
      else if (e.key === 'Tab') {   // 창이 떠 있는 동안 키보드 이동은 두 버튼 안에서만
        e.preventDefault();
        var i = Array.prototype.indexOf.call(buttons, document.activeElement);
        buttons[(i + (e.shiftKey ? -1 : 1) + buttons.length) % buttons.length].focus();
      }
    };
    document.addEventListener('keydown', onKey, true);
    wrap.onclick = function (e) { if (e.target === wrap) close(false); };   // 바깥을 누르면 계속하기
    wrap.querySelector('[data-exit="stay"]').onclick = function () { close(false); };
    wrap.querySelector('[data-exit="leave"]').onclick = function () { close(true); };
    wrap.querySelector('[data-exit="stay"]').focus();
  }
  /* 닫기(X)는 오른쪽: 화면 순서와 같게 진행 바 다음에 둠 (키보드·화면 읽기 순서도 진행 바 → 닫기) */
  function appHeader(withTabs, backId) {
    return `
      <header class="app-header">
        <h1 class="app-title">${escapeHtml(lesson.subtitle)} · ${escapeHtml(lesson.title)}</h1>
        ${withTabs ? progressArea() : ''}
        <button id="${backId || 'intro'}" class="icon-button" type="button" aria-label="학습 나가기" title="학습 나가기"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M19 6.41 17.59 5 12 10.59 6.41 5 5 6.41 10.59 12 5 17.59 6.41 19 12 13.41 17.59 19 19 17.59 13.41 12z"/></svg></button>
      </header>`;
  }
  /* 단계 + 진행률을 한 줄로: 4칸짜리 바
     - 끝난 단계: 꽉 찬 칸 + ✓ / 지금 단계: 칸 안에서 1/4씩 차오름 / 남은 단계: 빈 칸
     - 끝난 단계 이름을 누르면 다시 볼 수 있고, 남은 단계는 눌러도 반응 없음 */
  /* 모바일 진행 줄 옵션
     - labelSlide: 단계가 바뀌면 단계 이름이 이전 칸에서 새 칸으로 미끄러짐 */
  var MOBILE_UX = { labelSlide: true };
  function isMobile() { return window.matchMedia && window.matchMedia('(max-width: 720px)').matches; }
  function progressArea() {
    var p = stageProgress();
    return `
      <nav class="journey" aria-label="학습 단계와 진행률">
        <ol>${stages.map(function (name, i) {
          var current = i === state.stage;
          var done = state.completed.indexOf(i) !== -1;
          var fill = done ? 100 : stageProgress(i).percent;   // 단계마다 실제로 한 만큼 (덜 한 단계가 보이도록)
          var cls = ['seg', current ? 'current' : '', done ? 'done' : ''].join(' ').trim();
          var track = current
            ? `<span class="seg-track progress-bar"><span class="progress-track" role="progressbar" aria-label="${escapeHtml(p.label)}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${p.percent}"><i style="width:${fill}%"></i></span></span>`
            : `<span class="seg-track"><span class="progress-track"><i style="width:${fill}%"></i></span></span>`;
          return `<li class="${cls}"><button type="button" data-stage="${i}"${current ? ' aria-current="step"' : ''} aria-label="${escapeHtml(name)}${current ? ` ${p.current}/${p.total}` : done ? ' (완료)' : ''}">${track}<span class="seg-name">${done && !current ? '<span class="seg-check" aria-hidden="true">✓</span>' : ''}${escapeHtml(name)}${current ? ` <em>${p.current}/${p.total}</em>` : ''}</span></button></li>`;
        }).join('')}</ol>
      </nav>`;
  }
  function bindHeader() {
    document.getElementById('intro').onclick = confirmExit;
    document.querySelectorAll('[data-stage]').forEach(function (button) {
      button.onclick = function () {
        var target = Number(button.dataset.stage);
        stopListening(); stopSentenceListening(); set({ recording: false }); matchNote = null; set({ stage: target, answer: '', matchSelected: null });
      };
    });
  }

  /* ===== 1. 단어: 발음을 끝까지 들어야 뜻이 열리고 다음으로 넘어갈 수 있음 ===== */
  var MIN_LISTEN_MS = 1200;   // 음성이 짧거나 없어도 최소 이 시간은 듣도록
  var MAX_LISTEN_MS = 3000;   // onend가 오지 않는 브라우저 대비
  var listening = null;       // { index, timer } — 저장하지 않는 화면 상태

  function stopListening() {
    if (!listening) return;
    clearTimeout(listening.timer);
    listening = null;
    if (window.speechSynthesis) window.speechSynthesis.cancel();
  }
  function isRevealed(i) { return state.revealed.indexOf(i) !== -1; }
  var justRevealed = null;    // 방금 뜻이 열린 단어: 가림이 걷히는 애니메이션을 한 번만 적용
  var SPEAKER_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6.5 9H3.5v6h3l4.5 4V5z" fill="currentColor"/><path d="M15.5 8.8a4.5 4.5 0 0 1 0 6.4"/><path d="M18.4 6a8.5 8.5 0 0 1 0 12"/></svg>';

  /* 온보딩(코치마크): 단어 단계 처음 진입 시 한 번만, 카드를 비추며 사용법 안내 */
  var coachKey = 'vocab-up-coach-word';
  function coachSeen() { try { return localStorage.getItem(coachKey) === '1'; } catch (error) { return coachDismissed; } }
  var coachDismissed = false;
  function dismissCoach() {
    coachDismissed = true;
    try { localStorage.setItem(coachKey, '1'); } catch (error) { /* 저장이 막혀도 이번 접속 동안은 다시 안 보임 */ }
  }
  function shouldShowCoach() { return !coachDismissed && !coachSeen() && state.revealed.length === 0 && state.wordIndex === 0; }
  // 터치 안내 손가락 아이콘: 디자이너 제공 pointer.svg (선 아이콘, 색은 currentColor)
  // 터치 안내 손가락: 제공받은 cursor-hand.svg의 바깥 윤곽만 써서 채운 모양으로
  var HAND_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M9.49983 0.5C10.8804 0.500214 11.9998 1.61942 11.9998 3V6.80273C12.555 6.60536 13.1777 6.56765 13.8026 6.74121L18.8026 8.12988C20.1008 8.49069 20.9998 9.67301 20.9998 11.0205V15.501C20.9994 19.6427 17.6415 23.0008 13.4998 23.001C11.0416 23.001 9.17132 22.3082 7.68342 21.002C6.23362 19.7289 5.22494 17.938 4.33381 15.9014C3.40397 13.7762 2.88937 12.4806 2.6092 11.7236C2.25279 10.7598 2.7463 9.41299 4.08577 9.31934L4.33381 9.30859C5.38149 9.29414 6.27675 9.66016 6.99983 10.2598V3C6.99983 1.61929 8.11912 0.5 9.49983 0.5Z"/></svg>';

  // 단어장 카드 넘김 애니메이션
  var cardAnim = null;        // 'next' | 'prev' — 다음 렌더 때 한 번만 적용
  var turning = false;
  var FLIP_MS = 420;
  function reduceMotion() { return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; }
  function turnCard(direction, nextIndex) {
    if (turning) return;
    stopListening();
    if (reduceMotion()) { set({ wordIndex: nextIndex }); return; }
    if (direction === 'prev') {
      // 이전: 넘겼던 카드가 다시 덮이는 동안 아래에 받침 카드를 깔아 둠
      cardAnim = 'prev'; turning = true; set({ wordIndex: nextIndex });
      setTimeout(function () {
        turning = false;
        var deck = document.querySelector('.word-deck'); if (deck) deck.classList.remove('returning');
      }, FLIP_MS);
      return;
    }
    // 다음: 맨 위 카드를 위로 넘긴 뒤, 뒤에 있던 카드가 올라오며 다음 단어 표시
    var card = document.getElementById('wordCard');
    turning = true;
    card.classList.add('flip-out');
    card.parentNode.classList.add('turning');
    setTimeout(function () { turning = false; cardAnim = 'next'; set({ wordIndex: nextIndex }); }, FLIP_MS);
  }

  function renderWord() {
    var word = lesson.words[state.wordIndex];
    var revealed = isRevealed(state.wordIndex);
    var playing = !!listening && listening.index === state.wordIndex;
    var last = state.wordIndex === lesson.words.length - 1;
    var allDone = state.revealed.length === lesson.words.length;
    var coach = shouldShowCoach() && !playing;
    var left = lesson.words.length - 1 - state.wordIndex;   // 뒤에 남은 카드 수 (겹쳐 보이는 장수)
    var anim = cardAnim === 'next' ? 'rise-in' : cardAnim === 'prev' ? 'flip-in' : '';
    cardAnim = null;
      // 뜻: 듣기 전에는 "?" 빈칸으로 가려 두고(뜻과 같은 크기라 자리 유지), 들으면 그 자리에 뜻이 나타남
    var bottom = revealed ? `<span class="meaning ${justRevealed === state.wordIndex ? 'unveil' : ''}"><span class="meaning-text">${escapeHtml(word.meaning)}</span></span>`
      : `<span class="meaning masked" aria-hidden="true"><span class="meaning-text">${escapeHtml(word.meaning)}</span></span>`;
    justRevealed = null;
    return `
      <div class="activity-area"><section class="activity">
        <h2 class="instruction">단어를 듣고 뜻을 확인해보세요</h2>
        <div class="word-deck ${anim === 'flip-in' ? 'returning' : ''} ${coach ? 'coach-target' : ''}" data-left="${Math.min(left, 2)}">
        <button id="wordCard" class="word-card ${playing ? 'playing' : ''} ${anim}" type="button" aria-label="${escapeHtml(word.word)} 발음 듣기">
          <span class="sound-icon" aria-hidden="true">${SPEAKER_ICON}</span>
          <strong>${escapeHtml(word.word)}</strong>
          <span class="pron">${escapeHtml(word.pronunciation)}</span>
          ${bottom}
        </button>
        ${coach ? `
        <span class="coach-hand" aria-hidden="true">${HAND_ICON}</span>
        <div class="coach-guide">
          <p class="coach-message" id="coachMessage"><em>카드를 터치</em>하면<br>단어 발음을 들을 수 있어요</p>
          <button id="coachSkip" class="coach-skip" type="button">건너뛰기</button>
        </div>` : ''}
        </div>
      </section></div>
      ${coach ? `<div class="coach-overlay" id="coachOverlay" role="dialog" aria-modal="true" aria-labelledby="coachMessage"></div>` : ''}
      <footer class="bottom-actions">${state.wordIndex === 0 ? '' : '<button id="wordPrev" class="secondary action-button">이전 단어</button>'}<button id="wordNext" class="primary action-button" ${(last ? allDone : revealed) && !playing ? '' : 'disabled'}>${last ? doneLabel(0) : '다음 단어'}</button></footer>`;
  }
  function bindWord() {
    var overlay = document.getElementById('coachOverlay');
    if (overlay) {
      var closeCoach = function () { dismissCoach(); render(); var c = document.getElementById('wordCard'); if (c) c.focus({ preventScroll: true }); };
      overlay.onclick = closeCoach;
      document.getElementById('coachSkip').onclick = function (event) { event.stopPropagation(); closeCoach(); };
      document.getElementById('wordCard').focus({ preventScroll: true });
    }
    document.getElementById('wordCard').onclick = function () {
      if (shouldShowCoach()) dismissCoach();   // 안내대로 카드를 누르면 온보딩이 닫히면서 바로 발음 재생
      if (listening || turning) return;
      var index = state.wordIndex, started = Date.now();
      var done = function () {
        if (!listening || listening.index !== index) return;
        clearTimeout(listening.timer);
        listening = null;
        if (!isRevealed(index)) { state.revealed.push(index); justRevealed = index; }
        save(); render();
        var card = document.getElementById('wordCard'); if (card) card.focus({ preventScroll: true });
      };
      listening = { index: index, timer: setTimeout(done, MAX_LISTEN_MS) };
      render();
      speak(lesson.words[index].word, function () {
        setTimeout(done, Math.max(0, MIN_LISTEN_MS - (Date.now() - started)));
      });
    };
    var wordPrev = document.getElementById('wordPrev');
    if (wordPrev) wordPrev.onclick = function () {
      if (!state.wordIndex || turning) return;
      turnCard('prev', state.wordIndex - 1);
    };
    document.getElementById('wordNext').onclick = function () {
      if (listening || turning) return;
      if (state.wordIndex < lesson.words.length - 1) {
        if (isRevealed(state.wordIndex)) turnCard('next', state.wordIndex + 1);
      } else if (state.revealed.length === lesson.words.length) {
        completeStage(0);
      }
    };
  }

  /* ===== 2. 문장: 단어와 같은 순서형 — 정답을 맞혀야 다음 문장, 4개 모두 맞히면 완료 ===== */
  function isSentenceSolved(i) { return state.sentenceCompleted.indexOf(i) !== -1; }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && document.getElementById('coachOverlay')) { dismissCoach(); render(); }
  });

  var justSolvedSentence = null;   // 방금 맞힌 문장: 빈칸이 쏙 채워지는 모션 (다시 볼 때는 없음)
  function renderSentence() {
    var item = lesson.words[state.sentenceIndex];
    var solved = isSentenceSolved(state.sentenceIndex);
    var last = state.sentenceIndex === lesson.words.length - 1;
    var allDone = state.sentenceCompleted.length === lesson.words.length;
    var parts = item.question.split('@');
    var sentence = solved ? `${escapeHtml(parts[0])}<strong class="${justSolvedSentence === state.sentenceIndex ? 'fill-in' : ''}">${escapeHtml(item.answer)}</strong>${escapeHtml(parts[1] || '')}` : escapeHtml(item.question.replace('@', '__________'));
    return `
      <div class="activity-area"><section class="activity">
        <h2 class="instruction">빈칸에 알맞은 단어를 골라보세요</h2>
        <div class="sentence-card"><p>${sentence}</p><small>${escapeHtml(item.translation)}</small></div>
        <div class="choices">${item.choices.map(function (choice) {
          var cls = solved ? (choice === item.answer ? 'correct' + (justSolvedSentence === state.sentenceIndex ? ' pop' : '') : '') : (state.answer === choice ? 'wrong' : '');
          return `<button type="button" data-choice="${escapeHtml(choice)}" class="${cls}" ${solved ? 'disabled' : ''}>${cls.indexOf('correct') === 0 ? '<span class="choice-check" aria-hidden="true">✓</span>' : ''}${escapeHtml(choice)}</button>`;
        }).join('')}</div>
        <p class="choice-note${solved ? ' is-correct' : ''}" aria-live="polite">${solved ? '정답이에요! 완성된 문장을 읽어보세요.' : state.answer ? '다시 골라볼까요?' : ''}</p>
      </section></div>
      <footer class="bottom-actions"><button id="sentencePrev" class="secondary action-button">${state.sentenceIndex === 0 ? '이전 단계' : '이전 문장'}</button><button id="sentenceNext" class="primary action-button" ${(last ? allDone : solved) ? '' : 'disabled'}>${last ? doneLabel(1) : '다음 문장'}</button></footer>`;
  }
  function bindSentence() {
    document.querySelectorAll('[data-choice]').forEach(function (button) {
      button.onclick = function () {
        var index = state.sentenceIndex, item = lesson.words[index];
        if (isSentenceSolved(index)) return;
        var correct = button.dataset.choice === item.answer;
        if (correct) state.sentenceCompleted.push(index);   // 맞히는 순간 완료 처리
        justSolvedSentence = correct ? index : null;
        set({ answer: button.dataset.choice });
      };
    });
    document.getElementById('sentencePrev').onclick = function () {
      if (state.sentenceIndex > 0) set({ sentenceIndex: state.sentenceIndex - 1, answer: '' });
      else set({ stage: 0, answer: '' });   // 첫 문장에서는 앞 단계(단어)로
    };
    document.getElementById('sentenceNext').onclick = function () {
      if (state.sentenceIndex < lesson.words.length - 1) {
        if (isSentenceSolved(state.sentenceIndex)) set({ sentenceIndex: state.sentenceIndex + 1, answer: '' });
      } else if (state.sentenceCompleted.length === lesson.words.length) {
        completeStage(1);
      }
    };
  }

  /* ===== 3. 말하기: 문장 듣기는 단어 듣기와 같은 음표 버튼, 마이크는 음파 애니메이션 ===== */
  var sentenceListening = null;   // { index, timer } — 저장하지 않는 화면 상태
  // 채워진 마이크 아이콘: Google Material Icons 'mic' (Apache License 2.0)
  /* 마이크 권한이 꺼져 있을 때 안내
     - 처음 권한 요청은 휴대폰·브라우저 시스템 팝업이 함. 거부한 뒤에는 팝업이 다시 뜨지 않아 마이크를 눌러도 반응이 없으므로 안내 문구로 알려줌
     - 시안 확인용: 주소 뒤에 ?mic=denied 를 붙이면 거부된 상태로 보여줌 */
  var micDenied = false;
  var FORCE_MIC_DENIED = /[?&]mic=denied\b/.test(location.search);
  function checkMicDenied(cb) {
    if (FORCE_MIC_DENIED) { cb(true); return; }
    try {
      if (navigator.permissions && navigator.permissions.query) {
        navigator.permissions.query({ name: 'microphone' }).then(function (r) { cb(r.state === 'denied'); }, function () { cb(false); });
        return;
      }
    } catch (e) {}
    cb(false);
  }
  var MIC_ICON = '<svg class="mic-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 14c1.66 0 2.99-1.34 2.99-3L15 5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3zm5.3-3c0 3-2.54 5.1-5.3 5.1S6.7 14 6.7 11H5c0 3.41 2.72 6.23 6 6.72V21h2v-3.28c3.28-.48 6-3.3 6-6.72h-1.7z"/></svg>';

  function stopSentenceListening() {
    if (!sentenceListening) return;
    clearTimeout(sentenceListening.timer);
    sentenceListening = null;
    if (window.speechSynthesis) window.speechSynthesis.cancel();
  }

  /* 말하기 중: 화면 아래에서 블루 물결이 차오르며 출렁임 (저장하지 않는 화면 상태) */
  var tideRise = false;       // 방금 녹음을 시작했을 때만 차오르는 애니메이션
  // 마이크 아이콘과 같은 크기(38px 상자, 가로 폭 14/24)로 맞춘 정지 아이콘
  var MIC_STOP_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="3" fill="currentColor"/></svg>';
  function wavePath(amp, periods) {
    // 1440 너비에 같은 물결을 반복 → 절반만큼 옆으로 흘려도 끊김 없이 이어짐
    var w = 1440 / periods, d = 'M0 ' + amp, i;
    for (i = 0; i < periods; i += 1) {
      d += ' Q' + (i * w + w / 4) + ' 0 ' + (i * w + w / 2) + ' ' + amp + ' T' + ((i + 1) * w) + ' ' + amp;
    }
    return d + ' V' + (amp * 2 + 40) + ' H0 Z';
  }
  function tideMarkup() {
    var layers = [[62, 2], [56, 3]];   // [물결 높이, 화면 너비 2배 안 물결 수] — 높이가 클수록 굴곡이 깊고, 수가 적을수록 길게
    return '<div class="voice-tide' + (tideRise ? ' rise' : '') + '" id="voiceTide" aria-hidden="true">' +
      layers.map(function (l, i) {
        return '<div class="tide-layer t' + (i + 1) + '"><svg class="tide-wave" viewBox="0 0 1440 ' + (l[0] * 2 + 40) + '" preserveAspectRatio="none"><path d="' + wavePath(l[0], l[1]) + '"/></svg></div>';
      }).join('') + '</div>';
  }
  function fitTide() {
    var tide = document.getElementById('voiceTide'), mic = document.getElementById('mic');
    if (!tide || !mic) return;
    var top = mic.getBoundingClientRect().top;
    // 물결 바닥 = 화면 아래 (PC 박스에서는 박스 아래). 창 높이 대신 실제 바닥 위치로 계산해야 박스 안에서도 같은 비율로 차오름
    var bottom = tide.getBoundingClientRect().bottom;
    // 마이크 바로 위까지 덮음 (문장 카드는 가리지 않게) + 48px: 물결이 위로 출렁일 여유 공간
    tide.style.setProperty('--tide-h', Math.max(260, bottom - top + 34 + 48) + 'px');
  }
  window.addEventListener('resize', fitTide);
  function stopRecording(then) {
    var tide = document.getElementById('voiceTide');
    var area = document.querySelector('.mic-area');
    if (!tide || reduceMotion()) { then(); return; }
    // 물결이 회색으로 서서히 바뀌면서, 뒤쪽 물결부터 차례로 물이 빠지듯 가라앉음
    tide.classList.remove('rise'); tide.classList.add('ebb');
    if (area) area.classList.add('ending');
    setTimeout(then, 1500);
  }

  function renderSpeaking() {
    var item = lesson.words[state.speakingIndex];
    var playing = !!sentenceListening && sentenceListening.index === state.speakingIndex;
    var recording = !!state.recording;
    return `
      <div class="activity-area"><section class="activity">
        <h2 class="instruction">문장을 듣고, 자연스럽게 따라 말해보세요</h2>
        <div class="speak-card">
          <button id="listen" class="listen-button ${playing ? 'playing' : ''}" type="button" aria-label="${playing ? '문장 듣는 중' : '문장 듣기'}">
            <span class="sound-icon" aria-hidden="true">${SPEAKER_ICON}</span>
          </button>
          <p>${escapeHtml(item.example)}</p>
          <small>${escapeHtml(item.exampleTranslation || '')}</small>
        </div>
        <div class="mic-area ${recording ? 'is-recording' : ''}">
          <div class="mic-row">
          <button id="mic" class="mic ${recording ? 'recording' : ''}" type="button" aria-pressed="${recording}" aria-label="${recording ? '녹음 종료' : '말하기 시작'}">
            <span class="mic-ripple" aria-hidden="true"></span><span class="mic-ripple" aria-hidden="true"></span>
            ${MIC_ICON}
            <span class="mic-bars" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
            ${recording ? `<span class="mic-rec" aria-hidden="true"><span class="mic-stop-icon">${MIC_STOP_ICON}</span><span class="mic-rec-text">듣고 있어요</span></span>` : ''}
          </button>
          ${state.speakingIndex !== 0 || (stageDone(2) && !recording) || (micDenied && !recording) ? '' /* 말풍선 안내는 처음 학습할 때 첫 문장에서만 (복습 중엔 생략) */
            : recording
            ? `<p class="mic-tip" role="status"><span>말하기가 끝나면</span><span>눌러주세요.</span></p>`
            : (state.speakingDone ? '' : `<p class="mic-tip"><span>여기를 누르고</span><span>문장을 말해보세요.</span></p>`)}
          </div>
        </div>
        <p class="choice-note speak-note${state.speakingDone && !recording && !micDenied ? ' is-correct' : ''}" aria-live="polite">${recording ? '' /* 말하는 중: 비움 */
          : micDenied ? '마이크를 켜면 말하기를 할 수 있어요.<br>설정에서 마이크 사용을 허용해 주세요.' /* 마이크 권한 거부: 시스템 팝업이 다시 뜨지 않으므로 방법 안내 */
          : state.speakingDone ? (state.speakingIndex < lesson.words.length - 1 ? '잘했어요! 다음 문장도 말해볼까요?' : '잘했어요! 모든 문장을 말했어요.') /* 말한 뒤: 초록 칭찬 */
          : stageDone(2) ? '한 번 더 말해봐도 좋아요.' /* 복습 중: 다시 말하는 건 선택 */
          : state.speakingIndex === 0 ? '' /* 첫 문장은 말풍선 안내가 있으므로 숨김 */
          : '천천히 말해도 괜찮아요.' /* 말하기 전: 회색 격려 */}</p>
      </section></div>
      <footer class="bottom-actions"><button id="speakPrev" class="secondary action-button">${state.speakingIndex === 0 ? '이전 단계' : '이전 문장'}</button><button id="speakNext" class="primary action-button" ${(state.speakingDone || stageDone(2)) && !recording ? '' : 'disabled'}>${state.speakingIndex < lesson.words.length - 1 ? '다음 문장' : doneLabel(2)}</button></footer>
      ${recording ? tideMarkup() : ''}`;
  }
  function bindSpeaking() {
    document.getElementById('listen').onclick = function () {
      if (sentenceListening) return;
      var index = state.speakingIndex, started = Date.now();
      var done = function () {
        if (!sentenceListening || sentenceListening.index !== index) return;
        clearTimeout(sentenceListening.timer);
        sentenceListening = null;
        render();
      };
      sentenceListening = { index: index, timer: setTimeout(done, 8000) };   // onend가 오지 않을 때 대비
      if (state.recording) state.recording = false;                         // 듣는 동안은 녹음 중지
      render();
      speak(lesson.words[index].example, function () {
        setTimeout(done, Math.max(0, MIN_LISTEN_MS - (Date.now() - started)));
      });
    };
    var finish = function () { stopRecording(function () { set({ recording: false, speakingDone: true }); }); };
    document.getElementById('mic').onclick = function () {
      stopSentenceListening();
      if (state.recording) { finish(); return; }
      checkMicDenied(function (denied) {
        micDenied = denied;
        if (denied) { render(); return; }   // 권한이 꺼져 있으면 녹음 대신 안내만
        tideRise = true;
        set({ recording: true, speakingDone: false });
      });
    };
    if (state.recording) { tideRise = false; fitTide(); }
    document.getElementById('speakPrev').onclick = function () {
      stopSentenceListening();
      if (state.speakingIndex > 0) set({ speakingIndex: state.speakingIndex - 1, speakingDone: true, recording: false });   // 앞 문장은 이미 말한 문장
      else set({ stage: 1, recording: false });   // 첫 문장에서는 앞 단계(문장)로
    };
    document.getElementById('speakNext').onclick = function () {
      if ((!state.speakingDone && !stageDone(2)) || state.recording) return;   // 복습 중(이미 마친 단계)이면 다시 말하지 않아도 넘어감
      stopSentenceListening();
      state.speakingIndex < lesson.words.length - 1 ? set({ speakingIndex: state.speakingIndex + 1, speakingDone: false }) : completeStage(2);
    };
  }

  function ensureMatchOrder() {
    if (state.matchOrder.length !== lesson.words.length * 2) {
      state.matchOrder = shuffle(lesson.words.length * 2).map(function (n) { return { pair: n % lesson.words.length, type: n < lesson.words.length ? 'word' : 'meaning' }; }); save();
    }
  }
  /* 짝 맞추기도 문장처럼 누른 자리에서 바로 알려주기
     - 맞힌 짝: 두 카드에 ✓ + 초록으로 톡 → 1초 뒤 ✓가 빠지며 연하게 흐려짐 (자리는 그대로, 더 이상 누를 수 없음)
       아래에 초록 "정답이에요!"
     - 틀린 짝: 두 카드가 잠깐 빨갛게 흔들리고 원래대로 / 아래에 "다시 골라볼까요?" */
  var MATCH_STYLE = 'reveal';   // 'settle': 맞힌 짝이 연하게 흐려진 채 자리에 남고, 다 맞히면 카드들이 각자 짝을 찾아 나란히 재배열됨
                                // 'reveal': 맞힌 짝은 샥 사라지며 남은 카드가 빈자리를 채우고, 다 맞히면 짝끼리 나란히 줄로 이어진 채 다시 나타남
  var matchArranging = false;   // 흐리게 방식: 판 위 카드가 짝 자리로 날아가는 중
  var matchNote = null;      // { kind: 'correct' | 'wrong' | 'hint', text } — 저장하지 않는 화면 상태
  var matchJust = null;      // 방금 맞힌 짝 (✓가 톡 나타나는 모션)
  var matchWrong = null;     // 방금 틀린 두 카드 위치
  // 다 맞힌 뒤 짝 정리 화면을 보여줄지 (마지막 짝이 사라지는 동안은 아직 아님)
  function matchReveal() { return state.matched.length === lesson.words.length && matchJust === null; }
  function matchPairsMarkup() {
    return `<ol class="match-pairs${matchArranging ? ' arranging' : ''}">${lesson.words.map(function (w, i) {
      return `<li style="--i:${i}"><span class="pair-card" data-slot="${i}-word">${escapeHtml(w.word)}</span><span class="pair-line" aria-hidden="true"></span><span class="pair-card" data-slot="${i}-meaning">${escapeHtml(w.meaning)}</span></li>`;
    }).join('')}</ol>`;
  }
  // 되돌리기 아이콘: Google Material Icons 'replay' (Apache License 2.0)
  var RETRY_ICON = '<svg viewBox="4 1 16 20" aria-hidden="true"><path fill="currentColor" d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z"/></svg>';
  function renderMatching() {
    ensureMatchOrder();
    return `
      <div class="activity-area"><section class="activity">
        <h2 class="instruction">단어와 알맞은 뜻을 연결해보세요</h2>
        ${matchReveal() ? matchPairsMarkup() : `<div class="match-grid${MATCH_STYLE === 'reveal' ? ' vanish' : ''}">${state.matchOrder.map(function (card, i) {
          var matched = state.matched.indexOf(card.pair) !== -1;
          if (MATCH_STYLE === 'reveal' && matched && matchJust !== card.pair) return '';   // 이미 사라진 짝은 빼서 남은 카드가 자리를 채움
          var cls = [state.matchSelected === i ? 'selected' : '', matched ? 'matched' : '', matched && matchJust === card.pair ? 'pop' : '', matchWrong && matchWrong.indexOf(i) !== -1 ? 'wrong' : ''].join(' ').trim();
          return `<button type="button" data-card="${i}" class="${cls}" ${matched ? 'disabled' : ''}>${matched && matchJust === card.pair ? '<span class="choice-check" aria-hidden="true">✓</span>' : ''}${escapeHtml(card.type === 'word' ? lesson.words[card.pair].word : lesson.words[card.pair].meaning)}</button>`;
        }).join('')}</div>`}
        ${matchReveal()
          ? `<div class="choice-note is-correct match-done-note" aria-live="polite"><span>정답이에요! 모든 짝을 맞췄어요.</span><button id="matchRetry" class="retry-link" type="button">${RETRY_ICON}다시 맞춰보기</button></div>`
          : `<p class="choice-note${matchNote && matchNote.kind === 'correct' ? ' is-correct' : ''}" aria-live="polite">${matchNote ? matchNote.text : ''}</p>`}
      </section></div>
      <footer class="bottom-actions"><button id="matchPrev" class="secondary action-button">이전 단계</button><button id="matchDone" class="primary action-button" ${state.matched.length === lesson.words.length || stageDone(3) ? '' : 'disabled'}>${doneLabel(3)}</button></footer>`;
  }
  function bindMatching() {
    var justMatched = matchJust !== null;
    var lastJust = justMatched && state.matched.length === lesson.words.length;
    matchJust = null; matchWrong = null;   // 모션은 한 번만
    // 마지막 짝이 샥 사라진 뒤, 짝끼리 나란히 이어진 정리 화면으로 다시 나타남
    if (MATCH_STYLE === 'reveal' && lastJust) setTimeout(function () { if (state.stage === 3) render(); }, 850);
    // 흐리게 방식: ✓가 빠지고 흐려진 뒤, 각 카드가 지금 자리에서 짝 옆자리로 날아가 나란히 정리됨 (FLIP)
    else if (MATCH_STYLE === 'settle' && lastJust) setTimeout(function () {
      if (state.stage !== 3) return;
      var before = {};
      document.querySelectorAll('[data-card]').forEach(function (b) {
        var c = state.matchOrder[Number(b.dataset.card)];
        before[c.pair + '-' + c.type] = b.getBoundingClientRect();
      });
      matchArranging = true; render(); matchArranging = false;
      document.querySelectorAll('[data-slot]').forEach(function (el) {
        var from = before[el.dataset.slot]; if (!from) return;
        var to = el.getBoundingClientRect();
        el.animate([
          { transform: 'translate(' + (from.left - to.left) + 'px,' + (from.top - to.top) + 'px)', opacity: .6 },
          { transform: 'none', opacity: 1 }
        ], { duration: 550, easing: 'cubic-bezier(.4, 0, .2, 1)', fill: 'backwards' });
      });
    }, 1500);
    // 중간 짝: 샥 사라진 뒤 다시 그리면서, 남은 카드를 원래 자리에서 새 자리로 미끄러지듯 옮김 (FLIP)
    else if (MATCH_STYLE === 'reveal' && justMatched) setTimeout(function () {
      if (state.stage !== 3) return;
      var before = {};
      document.querySelectorAll('[data-card]').forEach(function (b) { before[b.dataset.card] = b.getBoundingClientRect(); });
      render();
      document.querySelectorAll('[data-card]').forEach(function (b) {
        var from = before[b.dataset.card]; if (!from) return;
        var to = b.getBoundingClientRect(), dx = from.left - to.left, dy = from.top - to.top;
        if (dx || dy) b.animate([{ transform: 'translate(' + dx + 'px,' + dy + 'px)' }, { transform: 'none' }], { duration: 320, easing: 'cubic-bezier(.3, .8, .3, 1)' });
      });
    }, 850);
    var wrongCards = document.querySelectorAll('.match-grid .wrong');   // 틀린 카드는 잠깐만 빨갛게
    if (wrongCards.length) setTimeout(function () { wrongCards.forEach(function (b) { b.classList.remove('wrong'); }); }, 700);
    document.querySelectorAll('[data-card]').forEach(function (button) {
      button.onclick = function () {
        var index = Number(button.dataset.card), card = state.matchOrder[index];
        if (state.matched.indexOf(card.pair) !== -1) return;
        if (state.matchSelected == null || state.matchSelected === index) {
          matchNote = { kind: 'hint', text: '짝이 되는 카드를 골라보세요.' };
          return set({ matchSelected: state.matchSelected === index ? null : index });
        }
        var selected = state.matchOrder[state.matchSelected];
        if (selected.type === card.type) {   // 같은 종류끼리는 선택만 바꿈
          matchNote = { kind: 'hint', text: card.type === 'word' ? '알맞은 뜻을 골라보세요.' : '알맞은 단어를 골라보세요.' };
          return set({ matchSelected: index });
        }
        if (selected.pair === card.pair) {
          state.matched.push(card.pair); matchJust = card.pair;
          matchNote = { kind: 'correct', text: state.matched.length === lesson.words.length ? '정답이에요! 모든 짝을 맞췄어요.' : '정답이에요! 짝을 맞췄어요.' };
        } else {
          matchWrong = [state.matchSelected, index];
          matchNote = { kind: 'wrong', text: '다시 골라볼까요?' };
        }
        set({ matchSelected: null });
      };
    });
    var retry = document.getElementById('matchRetry');
    if (retry) retry.onclick = function () {   // 카드를 새로 섞어 다시 맞추기 (완료 기록은 그대로)
      matchNote = null; matchJust = null; matchWrong = null;
      set({ matched: [], matchOrder: [], matchSelected: null });
    };
    document.getElementById('matchPrev').onclick = function () { set({ stage: 2 }); };
    document.getElementById('matchDone').onclick = function () { /* 다시 맞추는 중에도 이미 마친 단계면 완료 가능 */ if (state.matched.length === lesson.words.length || stageDone(3)) completeStage(3); };
  }

  function renderFinish() {
    app.innerHTML = `<section class="lesson-window"><div class="completion"><div class="finish-visual" id="finishVisual" aria-hidden="true" title="눌러서 다시 보기"><div class="finish-art finish-art-3d"><span class="f-pop"></span><span class="f-shadow"></span><img class="f-main f-thumb" src="images/waong3d/finish-thumb@2x.webp" srcset="images/waong3d/finish-thumb@1x.webp 1x, images/waong3d/finish-thumb@2x.webp 2x, images/waong3d/finish-thumb.webp 3x" alt="" style="left:10%;top:20.9%;width:80%"><img class="f-confetti" src="images/waong3d/finish-confetti-0@2x.webp" srcset="images/waong3d/finish-confetti-0@1x.webp 1x, images/waong3d/finish-confetti-0@2x.webp 2x, images/waong3d/finish-confetti-0.webp 3x" alt="" style="left:22.90%;top:0.00%;width:10.40%;--fx:250;--fy:474;--r:-220deg;--d:0.00s"><img class="f-confetti" src="images/waong3d/finish-confetti-1@2x.webp" srcset="images/waong3d/finish-confetti-1@1x.webp 1x, images/waong3d/finish-confetti-1@2x.webp 2x, images/waong3d/finish-confetti-1.webp 3x" alt="" style="left:3.21%;top:5.57%;width:10.29%;--fx:428;--fy:414;--r:180deg;--d:0.03s"><img class="f-confetti" src="images/waong3d/finish-confetti-2@2x.webp" srcset="images/waong3d/finish-confetti-2@1x.webp 1x, images/waong3d/finish-confetti-2@2x.webp 2x, images/waong3d/finish-confetti-2.webp 3x" alt="" style="left:85.40%;top:7.72%;width:9.73%;--fx:-312;--fy:384;--r:240deg;--d:0.06s"><img class="f-confetti" src="images/waong3d/finish-confetti-3@2x.webp" srcset="images/waong3d/finish-confetti-3@1x.webp 1x, images/waong3d/finish-confetti-3@2x.webp 2x, images/waong3d/finish-confetti-3.webp 3x" alt="" style="left:14.16%;top:12.35%;width:9.73%;--fx:332;--fy:334;--r:-160deg;--d:0.09s"><img class="f-confetti" src="images/waong3d/finish-confetti-4@2x.webp" srcset="images/waong3d/finish-confetti-4@1x.webp 1x, images/waong3d/finish-confetti-4@2x.webp 2x, images/waong3d/finish-confetti-4.webp 3x" alt="" style="left:81.97%;top:19.21%;width:11.73%;--fx:-290;--fy:253;--r:200deg;--d:0.12s"><img class="f-confetti" src="images/waong3d/finish-confetti-5@2x.webp" srcset="images/waong3d/finish-confetti-5@1x.webp 1x, images/waong3d/finish-confetti-5@2x.webp 2x, images/waong3d/finish-confetti-5.webp 3x" alt="" style="left:0.66%;top:22.73%;width:8.41%;--fx:460;--fy:200;--r:-260deg;--d:0.15s"><img class="f-confetti" src="images/waong3d/finish-confetti-6@2x.webp" srcset="images/waong3d/finish-confetti-6@1x.webp 1x, images/waong3d/finish-confetti-6@2x.webp 2x, images/waong3d/finish-confetti-6.webp 3x" alt="" style="left:90.82%;top:29.42%;width:9.18%;--fx:-358;--fy:144;--r:150deg;--d:0.18s"></div></div><span class="completion-eyebrow">LESSON COMPLETE</span><h2 class="completion-title">오늘의 학습을<br>모두 마쳤어요!</h2><p class="completion-desc">단어부터 짝 맞추기까지 멋지게 해냈어요.</p><div class="complete-actions"><button id="restart" class="secondary action-button">다시 학습하기</button><button id="finishClose" class="primary action-button">학습 마치기</button></div></div></section>`;
    document.getElementById('finishClose').onclick = closeLearningWindow;   // 학습 마치기: 창 닫기 (다시 열면 인트로의 복습하기)
    document.getElementById('restart').onclick = function () { state = Object.assign(freshState(), { screen: 'lesson' }); save(); render(); };
    // 와옹이를 누르면 결승선 모션 다시 재생
    var finishVisual = document.getElementById('finishVisual');
    finishVisual.onclick = function () {
      finishVisual.classList.add('replay'); void finishVisual.offsetWidth; finishVisual.classList.remove('replay');
    };
  }

  function renderLesson() {
    if (state.stage >= stages.length) return renderFinish();
    app.innerHTML = `<section class="lesson-window">${appHeader(true)}<div class="page"><div id="stage"></div></div></section>`;
    document.getElementById('stage').innerHTML = [renderWord, renderSentence, renderSpeaking, renderMatching][state.stage]();
    bindHeader(); [bindWord, bindSentence, bindSpeaking, bindMatching][state.stage]();
  }
  function render() {
    var prevName = document.querySelector('.seg.current .seg-name');
    var prevLeft = prevName ? prevName.getBoundingClientRect().left : null;
    var prevStage = lastRenderedStage;
    state.screen === 'intro' ? renderIntro() : renderLesson();
    lastRenderedStage = state.screen === 'lesson' ? state.stage : null;
    celebrateProgress();
    // 모바일: 단계가 바뀌면 이름이 이전 칸 자리에서 새 칸으로 미끄러져 옴
    if (MOBILE_UX.labelSlide && isMobile() && prevLeft !== null && prevStage !== null && prevStage !== state.stage) {
      var name = document.querySelector('.seg.current .seg-name');
      if (name) name.animate([{ transform: 'translateX(' + (prevLeft - name.getBoundingClientRect().left) + 'px)', opacity: .4 }, { transform: 'none', opacity: 1 }], { duration: 420, easing: 'cubic-bezier(.3, .8, .3, 1)' });
    }
  }
  var lastRenderedStage = null;

  /* 진행 줄 응원 와옹이
     같은 단계에서 진행 수가 늘어나면 칸이 이전 값에서 새 값으로 차오름.
     와옹이는 칸이 꽉 차는 순간(그 단계의 마지막 항목을 마쳤을 때)에만 한 번 나옴
     - 단계마다 응원 ↔ +1 레벨업 번갈아 */
  var lastProgress = null;
  var buddyTurn = 0;
  var BUDDY_MS = 2200;
  function celebrateProgress() {
    var bar = document.querySelector('.progress-bar');
    if (!bar) { lastProgress = null; return; }
    var p = stageProgress();
    var prev = lastProgress;
    lastProgress = { stage: state.stage, current: p.current, percent: p.percent };
    if (!prev || prev.stage !== state.stage || p.current <= prev.current) return;

    var fill = bar.querySelector('.progress-track i');
    fill.style.width = prev.percent + '%'; void fill.offsetWidth; fill.style.width = p.percent + '%';
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    if (p.current < p.total) return;

    var cheer = buddyTurn++ % 2 === 0;
    var buddy = document.createElement('span');
    buddy.className = 'buddy buddy-3d ' + (cheer ? 'buddy-cheer' : 'buddy-levelup');
    buddy.setAttribute('aria-hidden', 'true');
    buddy.style.left = 'clamp(20px, ' + p.percent + '%, calc(100% - 20px))';
    /* 새 와옹이(3D): 원본에서 캐릭터와 +1만 픽셀 그대로 잘라 겹침 (노란 반짝이 선은 사용하지 않음) */
    buddy.innerHTML = cheer
      ? '<img class="buddy-waong" src="images/waong3d/buddy-cheer-char.webp" alt="" style="left:0;top:0;width:100%">'
      : '<img class="buddy-waong" src="images/waong3d/buddy-levelup-char.webp" alt="" style="left:0;top:0;width:100%">' +
        '<img class="buddy-plus buddy-plus-1" src="images/waong3d/buddy-levelup-plus-1.webp" alt="" style="left:10.06%;top:12.89%;width:15.45%">' +
        '<img class="buddy-plus buddy-plus-2" src="images/waong3d/buddy-levelup-plus-2.webp" alt="" style="left:84.79%;top:68.69%;width:15.21%">';
    bar.appendChild(buddy);
    setTimeout(function () { buddy.remove(); }, BUDDY_MS);
  }
  render();
}());
