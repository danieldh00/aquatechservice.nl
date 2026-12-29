#!/usr/bin/env node
/**
 * Asks the test site a few things that must always hold, and which commit it runs. It keeps nothing and mails nothing, so it can
 * run at any time. scripts/release-gate.mjs uses it before a release; what a person or Claude has to look at is in docs/abuse-checks.md.
 *
 * Usage: node scripts/check-test-site.mjs [address]
 * Exit code: 0 = all good, 3 = something is wrong, 1 = error.
 */
import { execFileSync } from 'node:child_process'
import { pathToFileURL } from 'node:url'

export const TEST_SITE = process.env.RELEASE_TEST_SITE ?? 'https://aquatechservice.den-hollander.com'

/** With curl, that knows the proxy of a cloud session. Redirects are not followed. */
function ask(address, options = [], input = undefined) {
  const answer = execFileSync('curl', ['--silent', '--show-error', '--include', '--suppress-connect-headers', '--max-time', '20', ...options, address], {
    encoding: 'utf8',
    input,
    maxBuffer: 1 << 26,
    stdio: ['pipe', 'pipe', 'pipe'],
  })
  // Without the "100 Continue" before the answer to a large request.
  const [head, ...rest] = answer.replace(/^(HTTP\/\S+ 1\d\d.*?\r\n\r\n)+/s, '').split('\r\n\r\n')
  return { status: Number(/^\S+ (\d+)/.exec(head)?.[1]), headers: head.toLowerCase(), body: rest.join('\r\n\r\n') }
}

const JSON_ANSWER = ['--header', 'Accept: application/json']
/** Each gives what is wrong, or nothing. The question mark keeps a page out of the page cache, so that PHP, database and SSR all work. */
const page = (path) => [
  path,
  (site) => {
    const { status, headers, body } = ask(`${site}${path}`)
    if (status !== 200) return `status ${status}`
    if (!body.includes('data-server-rendered="true"')) return 'not rendered on the server'
    if (/^set-cookie:/m.test(headers)) return 'sets a cookie'
    if (!/^x-robots-tag: noindex/m.test(headers)) return 'can end up in search engines'
  },
]
const answers = (what, status, path, options = [], input = undefined) => [
  what,
  (site) => {
    const answer = ask(`${site}${path}`, options, input)
    if (answer.status !== status) return `status ${answer.status} instead of ${status}`
  },
]
const CHECKS = [
  page('/?check'),
  page('/contact?check'),
  page('/offerte-aanvragen?check'),
  answers('sitemap', 200, '/sitemap.xml'),
  answers('login screen', 200, '/login'),
  answers('admin without a login', 302, '/dashboard'),
  answers('data of the admin without a login', 401, '/updates/status', JSON_ANSWER),
  answers('photo of a visitor without a login', 401, '/contact/photo/1', JSON_ANSWER),
  answers('empty form', 422, '/contact/vraag/indienen', [...JSON_ANSWER, '--data', 'first_name=']),
  answers('large request where none belongs', 413, '/login', ['--header', 'Expect:', '--data-binary', '@-'], 'x'.repeat(2_000_000)),
]

/** @returns {{ commit: string | null, problems: string[] }} The commit is the first 12 characters, or null when the site does not tell. */
export function checkTestSite(site = TEST_SITE) {
  const problems = []
  let commit = null
  try {
    const { status, body } = ask(`${site}/release`)
    commit = (status === 200 && /^([0-9a-f]{12})-\d+\s*$/.exec(body)?.[1]) || null
  } catch (error) {
    return { commit, problems: [`${site}: ${error.stderr?.trim() || error.message}`] }
  }
  if (!commit) problems.push('/release: does not tell which commit runs')
  for (const [what, check] of CHECKS) {
    try {
      const wrong = check(site)
      if (wrong) problems.push(`${what}: ${wrong}`)
    } catch (error) {
      problems.push(`${what}: ${error.stderr?.trim() || error.message}`)
    }
  }
  return { commit, problems }
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? '').href) {
  const { commit, problems } = checkTestSite(process.argv[2])
  console.log(`TESTSITE: draait ${commit ?? 'een onbekende versie'}`)
  for (const problem of problems) console.log(`FOUT: ${problem}`)
  if (!problems.length) console.log(`GOED: ${CHECKS.length} controles`)
  process.exitCode = problems.length ? 3 : 0
}
