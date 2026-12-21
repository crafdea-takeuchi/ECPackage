// 編集画面で保存していない変更があるとき、画面を移動する前に確認する。
// 1つの画面に複数のフォームがあっても確認は1回だけ出すよう、変更の有無を調べる関数をまとめて持つ。
import { onBeforeUnmount, onMounted, onUpdated, watch } from 'vue';
import { router } from '@inertiajs/vue3';

export const UNSAVED_CHANGES_MESSAGE = '保存されていない項目があります。このページから移動しますか？';

const checks = new Set();
let removeListeners = null;

export function hasUnsavedChanges() {
  return [...checks].some(check => check());
}

// 保存や削除などの送信（GET 以外）では確認しない。ログアウトは送信でも画面を離れるため確認する。
// 先読みや同じ画面の一部の再読み込みは画面を離れないため確認しない。
export function leavesPage(visit) {
  if (visit.prefetch || visit.only?.length || visit.except?.length) return false;
  const pathname = visit.url instanceof URL ? visit.url.pathname : new URL(String(visit.url), 'http://localhost').pathname;
  return String(visit.method).toLowerCase() === 'get' || pathname === '/logout';
}

export function confirmLeaving(visit, win = window) {
  if (!leavesPage(visit) || !hasUnsavedChanges()) return true;
  return win.confirm(UNSAVED_CHANGES_MESSAGE);
}

// 再読み込みやタブを閉じるときは、ブラウザ標準の確認を出す（文言はブラウザが決める）。
function warnBeforeUnload(event) {
  if (!hasUnsavedChanges()) return;
  event.preventDefault();
  event.returnValue = '';
}

export function registerUnsavedChangesCheck(check, win = window, on = router.on.bind(router)) {
  checks.add(check);
  if (!removeListeners) {
    const removeBefore = on('before', event => confirmLeaving(event.detail.visit, win) ? undefined : false);
    win.addEventListener('beforeunload', warnBeforeUnload);
    removeListeners = () => {
      removeBefore();
      win.removeEventListener('beforeunload', warnBeforeUnload);
    };
  }

  return () => {
    checks.delete(check);
    if (!checks.size && removeListeners) {
      removeListeners();
      removeListeners = null;
    }
  };
}

// 保存していない入力欄に data-unsaved を付け、CSS で背景色を変える。
// 変更がない（保存した・元に戻した）ときの値を保存済みの値として覚え、それと異なる欄に印を付ける。
// 変更中に新しく現れた欄（明細の追加など）は、まだ保存されていないので印を付ける。
// 入力した時点で保存される欄や絞り込み用の欄には data-unsaved-ignore を付けて対象外にする。
const FIELD_SELECTOR = 'main input:not([type=file]):not([type=hidden]):not([type=submit]):not([type=button]), main select, main textarea';
const savedValues = new WeakMap();

function fieldValue(field) {
  if (field.type === 'checkbox' || field.type === 'radio') return field.checked;
  if (field.multiple) return [...field.selectedOptions].map(option => option.value).join('\n');
  return field.value;
}

// チェックボックスやラジオボタンは背景色が見えないため、囲んでいるラベルに印を付ける。
function markTarget(field) {
  return (field.type === 'checkbox' || field.type === 'radio') ? field.closest('label') ?? field : field;
}

// 保存済みの値を覚え直すのは、画面の表示・保存・元に戻したときだけにする（rebaseline）。
// 入力の操作では覚え直さない。日本語入力の変換中や .lazy の欄は、入力欄の値が変わってもフォームの値がまだ
// 変わっていないため、そこで覚え直すと変更前の値を失い、確定後に印が付かなくなる。
export function markUnsavedFields(root = globalThis.document, { rebaseline = true } = {}) {
  if (!root) return;
  const unsaved = hasUnsavedChanges();
  const marked = new Set();
  const fields = [...root.querySelectorAll(FIELD_SELECTOR)].filter(field => !field.closest('[data-unsaved-ignore]'));
  for (const field of fields) {
    if (!unsaved && (rebaseline || !savedValues.has(field))) savedValues.set(field, fieldValue(field));
    const changed = savedValues.has(field) ? savedValues.get(field) !== fieldValue(field) : unsaved;
    if (changed) marked.add(markTarget(field));
  }
  for (const element of root.querySelectorAll('[data-unsaved]')) {
    if (!marked.has(element)) element.removeAttribute('data-unsaved');
  }
  for (const element of marked) element.setAttribute('data-unsaved', '');
}

const INPUT_EVENTS = ['input', 'change', 'compositionstart', 'compositionend'];
let composing = false;
let scanScheduled = false;
let rebaselineScheduled = true;
function scheduleMarking(event) {
  if (event?.type === 'compositionstart') composing = true;
  if (event?.type === 'compositionend') composing = false;
  if (INPUT_EVENTS.includes(event?.type) || composing) rebaselineScheduled = false;
  if (scanScheduled) return;
  scanScheduled = true;
  setTimeout(() => {
    const rebaseline = rebaselineScheduled && !composing;
    scanScheduled = false;
    rebaselineScheduled = true;
    markUnsavedFields(undefined, { rebaseline });
  });
}

// check は保存していない変更があるときに true を返す関数。例：() => form.isDirty
export function useUnsavedChangesGuard(check) {
  let unregister = () => {};
  const scheduleFromVue = () => scheduleMarking();
  watch(check, scheduleFromVue, { flush: 'post' });
  onUpdated(scheduleFromVue);
  onMounted(() => {
    unregister = registerUnsavedChangesCheck(check);
    for (const type of INPUT_EVENTS) document.addEventListener(type, scheduleMarking, true);
    scheduleMarking();
  });
  onBeforeUnmount(() => {
    unregister();
    if (!checks.size) {
      for (const type of INPUT_EVENTS) document.removeEventListener(type, scheduleMarking, true);
    }
  });
}
