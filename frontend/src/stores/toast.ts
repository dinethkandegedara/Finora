import { defineStore } from 'pinia';
import { ref } from 'vue';

export type ToastTone = 'success' | 'info' | 'warning' | 'error';

export interface ToastItem {
  id: string;
  tone: ToastTone;
  title?: string;
  message: string;
  durationMs: number;
  paused: boolean;
}

export interface PushToastOptions {
  tone?: ToastTone;
  title?: string;
  message: string;
  durationMs?: number;
}

const MAX_ACTIVE_TOASTS = 5;
const DEFAULT_DURATION_MS: Record<ToastTone, number> = {
  success: 4500,
  info: 4500,
  warning: 6500,
  error: 6500,
};

let toastSeq = 0;

export const useToastStore = defineStore('toast', () => {
  const items = ref<ToastItem[]>([]);
  const timers = new Map<string, ReturnType<typeof setTimeout>>();

  function clearTimer(id: string): void {
    const timer = timers.get(id);
    if (timer !== undefined) {
      clearTimeout(timer);
      timers.delete(id);
    }
  }

  function scheduleDismiss(item: ToastItem): void {
    clearTimer(item.id);
    if (item.durationMs <= 0 || item.paused) {
      return;
    }
    const timer = setTimeout(() => {
      dismiss(item.id);
    }, item.durationMs);
    timers.set(item.id, timer);
  }

  function push(options: PushToastOptions): string {
    const tone: ToastTone = options.tone ?? 'info';
    const id = `toast-${++toastSeq}`;
    const item: ToastItem = {
      id,
      tone,
      title: options.title,
      message: options.message,
      durationMs: options.durationMs ?? DEFAULT_DURATION_MS[tone],
      paused: false,
    };

    items.value = [...items.value, item];

    while (items.value.length > MAX_ACTIVE_TOASTS) {
      const oldest = items.value[0];
      if (!oldest) {
        break;
      }
      dismiss(oldest.id);
    }

    scheduleDismiss(item);
    return id;
  }

  function success(message: string, title?: string): string {
    return push({ tone: 'success', message, title });
  }

  function info(message: string, title?: string): string {
    return push({ tone: 'info', message, title });
  }

  function warning(message: string, title?: string): string {
    return push({ tone: 'warning', message, title });
  }

  function error(message: string, title?: string): string {
    return push({ tone: 'error', message, title });
  }

  function dismiss(id: string): void {
    clearTimer(id);
    items.value = items.value.filter((item) => item.id !== id);
  }

  function pause(id: string): void {
    const target = items.value.find((item) => item.id === id);
    if (!target) {
      return;
    }
    target.paused = true;
    clearTimer(id);
  }

  function resume(id: string): void {
    const target = items.value.find((item) => item.id === id);
    if (!target) {
      return;
    }
    target.paused = false;
    scheduleDismiss(target);
  }

  function clear(): void {
    for (const id of Array.from(timers.keys())) {
      clearTimer(id);
    }
    items.value = [];
  }

  return {
    items,
    push,
    success,
    info,
    warning,
    error,
    dismiss,
    pause,
    resume,
    clear,
  };
});
