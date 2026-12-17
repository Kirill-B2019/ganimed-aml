/* | KB @CerberRus00 - Nexus Invest Team */
import './bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

document.addEventListener('alpine:init', () => {
    Alpine.data('processingGate', () => ({
        open: false,
        canClose: false,
        title: '',
        body: '',
        errorBody: '',
        showWaitTimer: false,
        formattedElapsed: '0:00',
        delayed: false,
        waitStatus: null,
        queueDelayedText: '',
        processingDelayedText: '',
        waitTimer: null,
        init() {
            const root = this.$el;
            this.title = root.dataset.processingTitle || '';
            this.body = root.dataset.processingBody || '';
            this.errorBody = root.dataset.processingError || '';

            window.addEventListener('processing-open', (event) => {
                const detail = event.detail || {};
                this.title = detail.title || root.dataset.processingTitle || this.title;
                this.body = detail.body || root.dataset.processingBody || this.body;
                this.canClose = detail.canClose === true;
                this.startWaitTimer(detail);
                this.show();
            });
            window.addEventListener('processing-error', (event) => {
                const detail = event.detail || {};
                this.title = detail.title || root.dataset.processingTitle || this.title;
                this.body = detail.body || '';
                this.canClose = true;
                this.show();
            });
            window.addEventListener('processing-close', () => this.hide());

            window.addEventListener('submit', (event) => {
                const form = event.target;
                if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-processing')) {
                    return;
                }
                if (form.dataset.processingBusy === 'true') {
                    event.preventDefault();
                    return;
                }
                form.dataset.processingBusy = 'true';
                form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
                    button.disabled = true;
                    button.setAttribute('aria-disabled', 'true');
                    const label = button.dataset.processingLabel;
                    if (label && button instanceof HTMLButtonElement) {
                        button.textContent = label;
                    }
                });
                this.title = form.dataset.processingTitle || root.dataset.processingTitle || this.title;
                this.body = form.dataset.processingBody || root.dataset.processingBody || this.body;
                this.show();
            }, true);
        },
        show() {
            this.open = true;
            document.documentElement.classList.add('overflow-hidden');
        },
        hide() {
            this.open = false;
            this.canClose = false;
            document.documentElement.classList.remove('overflow-hidden');
        },
        startWaitTimer(detail) {
            window.clearInterval(this.waitTimer);
            this.showWaitTimer = Number.isFinite(Number(detail.waitStartedAt)) && Number(detail.waitStartedAt) > 0;
            if (!this.showWaitTimer) {
                return;
            }

            this.waitStatus = detail.waitStatus;
            this.queueDelayedText = detail.queueDelayedText || '';
            this.processingDelayedText = detail.processingDelayedText || '';
            const update = () => {
                const elapsed = Math.max(0, Math.floor(Date.now() / 1000) - Number(detail.waitStartedAt));
                const minutes = Math.floor(elapsed / 60);
                const seconds = elapsed % 60;
                this.formattedElapsed = `${minutes}:${String(seconds).padStart(2, '0')}`;
                this.delayed = elapsed >= 300;
            };

            update();
            this.waitTimer = window.setInterval(update, 1000);
        },
        retry(url, body) {
            this.body = body || this.body;
            this.show();
            window.axios.post(url)
                .then((response) => {
                    if (response.data?.ok === false) {
                        throw new Error(response.data.error || 'Request failed');
                    }
                    window.location.reload();
                })
                .catch(() => {
                    window.dispatchEvent(new CustomEvent('processing-error', {
                        detail: { body: this.errorBody },
                    }));
                });
        },
    }));

    Alpine.data('checkWaiter', (opts) => ({
        init() {
            if (opts.pending || opts.enrich) {
                const title = opts.scanTitle || '';
                const body = opts.pending ? (opts.scanBody || '') : (opts.enrichBody || '');
                window.dispatchEvent(new CustomEvent('processing-open', {
                    detail: {
                        title,
                        body,
                        canClose: opts.pending && opts.providersPending,
                        waitStartedAt: opts.pending && opts.providersPending ? opts.providerWaitStartedAt : null,
                        waitStatus: opts.providerStatus,
                        queueDelayedText: opts.queueDelayedText,
                        processingDelayedText: opts.processingDelayedText,
                    },
                }));

                if (opts.pending) {
                    this.poll();
                    return;
                }
                this.enrich();
                return;
            }

            if (opts.providersPending) {
                window.dispatchEvent(new CustomEvent('processing-open', {
                    detail: {
                        title: opts.scanTitle || '',
                        body: opts.providerBody || opts.scanBody || '',
                        canClose: true,
                        waitStartedAt: opts.providerWaitStartedAt,
                        waitStatus: opts.providerStatus,
                        queueDelayedText: opts.queueDelayedText,
                        processingDelayedText: opts.processingDelayedText,
                    },
                }));
                this.poll();
            }
        },
        poll() {
            this.timer = window.setInterval(() => {
                window.axios.get(opts.statusUrl).then((response) => {
                    const data = response.data || {};
                    const paBusy = ['pending', 'processing'].includes(data.publicaml_status);
                    const checkDone = !opts.pending || data.status !== 'pending';
                    if (opts.providersPending && data.publicaml_status !== opts.providerStatus) {
                        window.location.reload();
                        return;
                    }
                    if (checkDone && (!opts.providersPending || !paBusy)) {
                        window.location.reload();
                    }
                }).catch(() => {
                    window.clearInterval(this.timer);
                    window.dispatchEvent(new CustomEvent('processing-error', {
                        detail: {
                            title: opts.scanTitle || '',
                            body: opts.networkErrorBody || '',
                        },
                    }));

                });
            }, 4000);
        },
        enrich() {
            window.axios.post(opts.enrichUrl)
                .then((response) => {
                    if (response.data?.ok === false) {
                        throw new Error(response.data.error || 'Request failed');
                    }
                    window.location.reload();
                })
                .catch(() => {
                    window.dispatchEvent(new CustomEvent('processing-error', {
                        detail: {
                            title: opts.scanTitle || '',
                            body: opts.networkErrorBody || '',
                        },
                    }));

                    Alpine.data('providerWaitTimer', (opts) => ({
                        status: opts.status,
                        elapsed: 0,
                        formatted: '0:00',
                        delayed: false,
                        init() {
                            const update = () => {
                                this.elapsed = Math.max(0, Math.floor(Date.now() / 1000) - opts.startedAt);
                                const minutes = Math.floor(this.elapsed / 60);
                                const seconds = this.elapsed % 60;
                                this.formatted = `${minutes}:${String(seconds).padStart(2, '0')}`;
                                this.delayed = this.elapsed >= 300;
                            };

                            update();
                            this.timer = window.setInterval(update, 1000);
                        },
                        destroy() {
                            window.clearInterval(this.timer);
                        },
                    }));
                });
        },
        destroy() {
            if (this.timer) {
                window.clearInterval(this.timer);
            }
        },
    }));
});

Alpine.start();
