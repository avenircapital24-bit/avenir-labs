import { ref } from 'vue';

const toasts = ref([]);
let idCounter = 0;

export function useToast() {
  const add = ({
    type = 'success',
    title = null,
    message = '',
    duration = 4000,
    icon = null,
    action = null,
  }) => {
    const id = ++idCounter;

    // Default titles based on type if not provided
    let defaultTitle = 'Pemberitahuan';
    if (type === 'success') defaultTitle = 'Berhasil';
    else if (type === 'error') defaultTitle = 'Terjadi Kesalahan';
    else if (type === 'warning') defaultTitle = 'Perhatian';
    else if (type === 'info') defaultTitle = 'Informasi';

    const toastItem = {
      id,
      type,
      title: title || defaultTitle,
      message: typeof message === 'string' ? message : (message?.text || message?.message || ''),
      duration,
      icon,
      action,
      createdAt: Date.now(),
      paused: false,
      remaining: duration,
      timer: null,
      startTime: Date.now(),
    };

    if (duration > 0) {
      toastItem.timer = setTimeout(() => {
        remove(id);
      }, duration);
    }

    toasts.value.unshift(toastItem);

    // Limit maximum stacked toasts to 4
    if (toasts.value.length > 4) {
      const removed = toasts.value.pop();
      if (removed?.timer) clearTimeout(removed.timer);
    }

    return id;
  };

  const remove = (id) => {
    const index = toasts.value.findIndex((t) => t.id === id);
    if (index !== -1) {
      const item = toasts.value[index];
      if (item.timer) clearTimeout(item.timer);
      toasts.value.splice(index, 1);
    }
  };

  const pause = (id) => {
    const item = toasts.value.find((t) => t.id === id);
    if (item && item.timer && !item.paused) {
      clearTimeout(item.timer);
      item.remaining -= Date.now() - item.startTime;
      item.paused = true;
    }
  };

  const resume = (id) => {
    const item = toasts.value.find((t) => t.id === id);
    if (item && item.paused && item.remaining > 0) {
      item.startTime = Date.now();
      item.paused = false;
      item.timer = setTimeout(() => {
        remove(id);
      }, item.remaining);
    }
  };

  const clear = () => {
    toasts.value.forEach((t) => {
      if (t.timer) clearTimeout(t.timer);
    });
    toasts.value = [];
  };

  const success = (msg, options = {}) => {
    if (typeof msg === 'object') {
      return add({ ...msg, type: 'success' });
    }
    return add({ ...options, message: msg, type: 'success' });
  };

  const error = (msg, options = {}) => {
    if (typeof msg === 'object') {
      return add({ ...msg, type: 'error' });
    }
    return add({ ...options, message: msg, type: 'error' });
  };

  const warning = (msg, options = {}) => {
    if (typeof msg === 'object') {
      return add({ ...msg, type: 'warning' });
    }
    return add({ ...options, message: msg, type: 'warning' });
  };

  const info = (msg, options = {}) => {
    if (typeof msg === 'object') {
      return add({ ...msg, type: 'info' });
    }
    return add({ ...options, message: msg, type: 'info' });
  };

  return {
    toasts,
    add,
    remove,
    pause,
    resume,
    clear,
    success,
    error,
    warning,
    info,
  };
}

// Global convenience singleton
export const toast = useToast();
if (typeof window !== 'undefined') {
  window.$toast = toast;
}
