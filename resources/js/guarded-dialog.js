/**
 * Alpine state of a popup whose form is already on the page and posts normally (Phân quyền). It closes only through
 * `requestClose()`: unsaved changes ask first through the shared LF confirmation dialog, as the fetched form popups do.
 *
 * With `closeUrl` the page goes there once the popup is closed (a popup opened by the address, or one shown again with
 * errors); without it the form goes back to how it was, so opening it again starts clean.
 */
export const formState = (form, FormDataCtor = globalThis.FormData) =>
    [...new FormDataCtor(form)].filter(([key]) => key !== '_token').map(([key, value]) => `${key}=${value}`).join('\n');

export const guardedDialog = ({ closeUrl = '', startsDirty = false, discard = {} } = {}, win = globalThis.window) => ({
    submitting: false,
    asking: false,
    snapshot: '',
    form() { return this.$root.querySelector('form'); },
    init() { this.$nextTick(() => { this.snapshot = formState(this.form(), win.FormData); }); },
    dirty() { return startsDirty || formState(this.form(), win.FormData) !== this.snapshot; },
    async requestClose() {
        if (this.submitting || this.asking) return;
        if (this.dirty()) {
            this.asking = true;
            const agreed = await win.LFConfirm.open({ ...discard, tone: 'danger' });
            this.asking = false;
            if (!agreed) return;
        }
        this.$root.close();
    },
    closed() {
        if (this.submitting) return;
        if (closeUrl) win.location.assign(closeUrl);
        else this.form().reset();
    },
    onSubmit(event) {
        if (this.submitting) event.preventDefault();
        else this.submitting = true;
    },
});
