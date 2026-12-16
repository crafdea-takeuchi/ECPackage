// 編集画面で保存していない変更があるとき、画面を移動する前に確認する。
// 1つの画面に複数のフォームがあっても確認は1回だけ出すよう、変更の有無を調べる関数をまとめて持つ。
import { onBeforeUnmount, onMounted } from 'vue';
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

// check は保存していない変更があるときに true を返す関数。例：() => form.isDirty
export function useUnsavedChangesGuard(check) {
  let unregister = () => {};
  onMounted(() => { unregister = registerUnsavedChangesCheck(check); });
  onBeforeUnmount(() => unregister());
}
