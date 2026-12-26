/** After a press of "Send", goes to the top, where the answer stands, or to the first mistake. Closed "loading details" are opened around it. */
export const firstMistake = () => ({
  async send() {
    const form = this.$root;

    await this.$wire.submit();
    this.$nextTick(() => {
      const wrong = form.isConnected ? form.querySelector('[aria-invalid="true"]') : null;

      if (!wrong) {
        window.scrollTo({ top: 0 });

        return;
      }

      wrong.closest('details')?.setAttribute('open', '');
      (wrong.matches('fieldset') ? wrong.querySelector('input') : wrong)?.focus();
    });
  },
});

/** "I am at the factory now": the phone says where it is, once and only after this press. */
export const herePlace = () => ({
  finding: false,
  denied: false,
  canFind: 'geolocation' in navigator,
  find() {
    this.finding = true;
    this.denied = false;
    navigator.geolocation.getCurrentPosition(
      ({ coords }) => this.$wire.locate(coords.latitude, coords.longitude).finally(() => (this.finding = false)),
      () => {
        this.finding = false;
        this.denied = true;
      },
      { enableHighAccuracy: true, timeout: 20000, maximumAge: 60000 },
    );
  },
});
