// Contact form: checks the fields, sends the enquiry as JSON, and reports every outcome clearly.
const form = document.querySelector<HTMLFormElement>('#contact-form');

if (form) {
  const alertBox = form.querySelector<HTMLElement>('[data-form-alert]') as HTMLElement;
  const submit = form.querySelector<HTMLButtonElement>('[data-submit]') as HTMLButtonElement;
  const success = document.querySelector<HTMLElement>('[data-form-success]') as HTMLElement;
  const endpoint = form.dataset.endpoint ?? '/api/v1/contact';
  const fields = ['name', 'email', 'organisation', 'enquiry_type', 'subject', 'message', 'budget_range', 'privacy_accepted'];

  const control = (name: string) => form.elements.namedItem(name) as HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | null;
  const errorFor = (name: string) => form.querySelector<HTMLElement>(`[data-error-for="${name}"]`);

  const clearErrors = () => {
    alertBox.hidden = true;
    alertBox.textContent = '';
    for (const name of fields) {
      const message = errorFor(name);
      if (message) { message.hidden = true; message.textContent = ''; }
      control(name)?.removeAttribute('aria-invalid');
    }
  };

  const showFieldErrors = (errors: Record<string, string>) => {
    let first: HTMLElement | null = null;
    for (const [name, text] of Object.entries(errors)) {
      const message = errorFor(name);
      const input = control(name);
      if (!message || !input) continue;
      message.textContent = text;
      message.hidden = false;
      input.setAttribute('aria-invalid', 'true');
      first ??= input;
    }
    return first;
  };

  const showAlert = (text: string) => {
    alertBox.textContent = text;
    alertBox.hidden = false;
    alertBox.focus();
  };

  const setBusy = (busy: boolean) => {
    submit.disabled = busy;
    form.setAttribute('aria-busy', String(busy));
    submit.textContent = busy ? 'Sending...' : 'Send message';
  };

  // Live character count for the message.
  const message = control('message') as HTMLTextAreaElement | null;
  const counter = form.querySelector<HTMLElement>('[data-counter-for="message"]');
  if (message && counter) {
    const update = () => { counter.textContent = `${message.value.length} of 5000 characters`; };
    message.addEventListener('input', update);
    update();
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    clearErrors();

    // Browser validation first, with our own wording placement.
    const invalid: Record<string, string> = {};
    for (const name of fields) {
      const input = control(name);
      if (input && !input.checkValidity()) {
        invalid[name] = name === 'privacy_accepted' ? 'Please confirm that you have read the privacy notice.' : input.validationMessage;
      }
    }
    if (Object.keys(invalid).length > 0) {
      showFieldErrors(invalid)?.focus();
      return;
    }

    const data = new FormData(form);
    const payload: Record<string, unknown> = {};
    for (const name of [...fields, 'website']) {
      if (name === 'privacy_accepted') continue;
      const value = String(data.get(name) ?? '').trim();
      if (value !== '') payload[name] = value;
    }
    payload.privacy_accepted = (control('privacy_accepted') as HTMLInputElement).checked;

    setBusy(true);
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
      });

      if (response.status === 201) {
        const body = await response.json();
        form.hidden = true;
        const reference = success.querySelector<HTMLElement>('[data-reference]');
        if (reference) reference.textContent = body?.data?.reference ?? '';
        success.hidden = false;
        success.focus();
        return;
      }

      if (response.status === 422) {
        const body = await response.json();
        const errors: Record<string, string> = {};
        for (const [name, messages] of Object.entries<string[]>(body?.errors ?? {})) {
          if (fields.includes(name)) errors[name] = messages[0];
        }
        const first = showFieldErrors(errors);
        if (first) first.focus();
        else showAlert('Some details need another look. Please check the form and try again.');
        return;
      }

      if (response.status === 429) {
        showAlert('You have sent several messages recently. Please wait a while before trying again, or use one of the other contact options.');
        return;
      }

      showAlert('Something went wrong on my side and your message was not sent. Please try again in a moment, or use one of the other contact options.');
    } catch {
      showAlert('The message could not be sent. Please check your internet connection and try again.');
    } finally {
      setBusy(false);
    }
  });
}
