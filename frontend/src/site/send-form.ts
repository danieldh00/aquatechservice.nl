/** The first message per field; `form` is about all of it. */
export type FormErrors = Partial<Record<string, string>>

const FAILED = 'Het versturen is niet gelukt. Probeer het nog eens of bel ons.'

/** Sends a form as the browser would, and gives the address to go to or the errors to show. */
export async function sendForm(
  form: HTMLFormElement,
): Promise<{ redirect: string } | { redirect?: undefined; errors: FormErrors }> {
  try {
    const response = await fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      headers: { Accept: 'application/json' },
    })
    const answer = (await response.json()) as {
      redirect?: string
      errors?: Record<string, string[]>
    }
    if (response.ok && answer.redirect !== undefined) return { redirect: answer.redirect }
    const errors = Object.entries(answer.errors ?? {}).map(([name, texts]) => [
      name,
      texts[0] ?? FAILED,
    ])
    return { errors: errors.length > 0 ? Object.fromEntries(errors) : { form: FAILED } }
  } catch {
    return { errors: { form: FAILED } }
  }
}
