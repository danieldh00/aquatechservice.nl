export interface FoundAddress {
  address: string | null
  message: string | null
}

const FAILED = 'Het adres kan nu niet worden opgezocht. U kunt het formulier gewoon versturen.'

/** Asks our own server for the street and town. Never throws: without an answer the form can still be sent. */
export async function findAddress(
  postcode: string,
  houseNumber: string,
  suffix: string,
): Promise<FoundAddress> {
  try {
    const query = new URLSearchParams({ postcode, house_number: houseNumber, suffix })
    const response = await fetch(`/contact/adres?${query.toString()}`, {
      headers: { Accept: 'application/json' },
    })
    const answer = (await response.json()) as Partial<FoundAddress>
    const address = answer.address ?? null
    return { address, message: address === null ? (answer.message ?? FAILED) : null }
  } catch {
    return { address: null, message: FAILED }
  }
}
