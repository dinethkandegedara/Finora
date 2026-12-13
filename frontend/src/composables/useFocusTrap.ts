import { nextTick, onBeforeUnmount, watch, type Ref } from 'vue';

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(', ');

export interface UseFocusTrapOptions {
  persistent?: Ref<boolean> | (() => boolean);
  onEscape?: () => void;
}

function getFocusableElements(container: HTMLElement): HTMLElement[] {
  const candidates = Array.from(container.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR));
  return candidates.filter((el) => {
    if (el.hasAttribute('disabled') || el.getAttribute('aria-hidden') === 'true') {
      return false;
    }
    return true;
  });
}

export function useFocusTrap(
  containerRef: Ref<HTMLElement | null>,
  isOpen: Ref<boolean>,
  options: UseFocusTrapOptions = {},
): void {
  let previouslyFocused: HTMLElement | null = null;
  let listenerAttached = false;

  function isPersistent(): boolean {
    if (typeof options.persistent === 'function') {
      return options.persistent();
    }
    if (options.persistent && 'value' in options.persistent) {
      return options.persistent.value;
    }
    return false;
  }

  function handleKeydown(event: KeyboardEvent): void {
    if (!isOpen.value) {
      return;
    }

    if (event.key === 'Escape') {
      if (!isPersistent()) {
        event.preventDefault();
        options.onEscape?.();
      }
      return;
    }

    if (event.key !== 'Tab') {
      return;
    }

    const container = containerRef.value;
    if (!container) {
      return;
    }

    const focusables = getFocusableElements(container);
    if (focusables.length === 0) {
      event.preventDefault();
      container.focus();
      return;
    }

    const first = focusables[0];
    const last = focusables[focusables.length - 1];
    if (!first || !last) {
      return;
    }

    const active = document.activeElement as HTMLElement | null;

    if (event.shiftKey) {
      if (!active || active === first || !container.contains(active)) {
        event.preventDefault();
        last.focus();
      }
    } else if (!active || active === last || !container.contains(active)) {
      event.preventDefault();
      first.focus();
    }
  }

  function activate(): void {
    if (typeof document === 'undefined') {
      return;
    }

    previouslyFocused =
      document.activeElement instanceof HTMLElement ? document.activeElement : null;

    if (!listenerAttached) {
      document.addEventListener('keydown', handleKeydown);
      listenerAttached = true;
    }

    void nextTick(() => {
      const container = containerRef.value;
      if (!container || !isOpen.value) {
        return;
      }

      const focusables = getFocusableElements(container);
      const target = focusables[0] ?? container;
      target.focus();
    });
  }

  function deactivate(): void {
    if (typeof document !== 'undefined' && listenerAttached) {
      document.removeEventListener('keydown', handleKeydown);
      listenerAttached = false;
    }

    if (previouslyFocused && previouslyFocused.isConnected) {
      previouslyFocused.focus();
    }
    previouslyFocused = null;
  }

  watch(
    isOpen,
    (open) => {
      if (open) {
        activate();
      } else {
        deactivate();
      }
    },
    { immediate: true },
  );

  onBeforeUnmount(() => {
    deactivate();
  });
}
