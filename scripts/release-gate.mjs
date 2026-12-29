#!/usr/bin/env node
/**
 * Brings what Daniël approved from `develop` to `main` (= live). Same idea as the release gate of danieldh00/Aquatech, smaller.
 * It lists the merges on develop that main does not have, takes the oldest ones up to the first that is not approved, and with
 * --open makes one pull request to main of exactly those, on a branch of its own that later merges cannot change.
 * It never merges: the required checks and reviews do that, through auto-merge. Runbook: docs/pull-requests.md.
 *
 * Usage: node scripts/release-gate.mjs [--requests <file.json>]... [--approved 70,71] [--tested <commit>] [--audited <commit>] [--open]
 *   --requests  the unchanged answer of the dashboard tool list-open-requests or get-request
 *   --approved  numbers of pull requests that Daniël approved in his own words, for work without a melding
 *   --tested    the commit of develop that ran on the test site when somebody went through docs/abuse-checks.md there
 *   --audited   the same for the short audit of the whole, that only a large release needs
 *   --open      act: open the release, or close an open one that lost its approval. Without it nothing is changed.
 * An approval of a melding counts when a person gave it with the button in the dashboard, after the test site had the last
 * change of that melding. One that Claude gave does not: Daniël wants to see it himself first (2026-12-29).
 * A release only opens when --tested has everything that is in it, and the test site runs that and passes check-test-site.mjs now.
 * Exit code: 0 = ready, opened or nothing to do; 3 = something has to happen first; 1 = error.
 */
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { parseArgs } from 'node:util'
import { checkTestSite } from './check-test-site.mjs'

const REPOSITORY = process.env.RELEASE_REPOSITORY ?? 'danieldh00/aquatechservice.nl'
const MAIN = 'origin/main'
const DEVELOP = 'origin/develop'
/** Minutes until the test site runs a merge: its timer and the build. An earlier approval was about the old version. */
const ROLLOUT_MINUTES = 25
/** Nothing of this shows on the site. It goes along with a release and does not start one. */
const TECHNICAL = /^(\.github|\.claude|docs|scripts|vps)\/|^[^/]+\.md$/

/** A release is large with this many visible changes, or with one of these files: the server, signing in, the form and its mail, the cache. */
const LARGE = 5
const SENSITIVE =
  /^(ops\/(?!smoke-test)|vps\/scripts\/)|^backend\/(bootstrap|config)\/|^backend\/app\/(Support|Domains\/(Contact|Mail|Updates))\/|^backend\/app\/Domains\/(Cms\/.*(Login|Mfa|Password|User|Account)|Site\/PageCache)/

const { values: options } = parseArgs({
  options: {
    requests: { type: 'string', multiple: true, default: [] },
    approved: { type: 'string', default: '' },
    tested: { type: 'string', default: '' },
    audited: { type: 'string', default: '' },
    open: { type: 'boolean', default: false },
  },
})

const run = (command, args, input) =>
  execFileSync(command, args, { encoding: 'utf8', input, maxBuffer: 1 << 28, stdio: ['pipe', 'pipe', 'pipe'] }).trim()
const git = (...args) => run('git', args)
const lines = (...args) => git(...args).split('\n').filter(Boolean)
function api(path, method = 'GET', body = undefined) {
  const answer = run('gh', ['api', `repos/${REPOSITORY}/${path}`, '-X', method, ...(body ? ['--input', '-'] : [])], body && JSON.stringify(body))
  return answer ? JSON.parse(answer) : null
}
function isAncestor(older, newer) {
  try {
    git('merge-base', '--is-ancestor', older, newer)
    return true
  } catch (error) {
    if (error.status === 1) return false
    throw error
  }
}
/** The tree of a merge, or null when it conflicts. */
function mergeTree(ours, theirs) {
  try {
    return git('merge-tree', '--write-tree', ours, theirs)
  } catch (error) {
    if (error.status === 1) return null
    throw error
  }
}

const approvedPulls = new Set(options.approved.split(',').filter(Boolean).map(Number))
if ([...approvedPulls].some((number) => !Number.isInteger(number))) throw new Error('--approved takes numbers, such as 70,71')
const requests = new Map()
for (const file of options.requests) {
  const answer = JSON.parse(readFileSync(file, 'utf8'))
  const list = answer.requests ?? (answer.request && [answer.request])
  if (!Array.isArray(list) || answer.truncated) throw new Error(`${file} is not a complete answer of list-open-requests or get-request`)
  for (const request of list) requests.set(request.code, request)
}

/** A code in another place of the text is only a reference. */
function meldingen(pull) {
  const named = pull.body?.split(/\r?\n/).filter((line) => /^[\s*_>-]*melding(en)?[\s*_]*:/i.test(line)) ?? []
  return [...new Set([pull.title, ...named].join('\n').match(/\bTAK-\d{4,}\b/g) ?? [])]
}

/** The merges of develop that main does not have, oldest first. */
function readChanges(head) {
  const changes = []
  for (const sha of lines('rev-list', '--first-parent', '--reverse', `${MAIN}..${head}`)) {
    const [parents, date, subject] = git('show', '-s', '--format=%P%n%cI%n%s', sha).split('\n')
    const [parent, second] = parents.split(' ')
    // main brought back into develop, without anything else in it.
    if (second && isAncestor(second, MAIN) && mergeTree(parent, second) === git('rev-parse', `${sha}^{tree}`)) continue
    const pull = api(`commits/${sha}/pulls`).find((candidate) => candidate.merge_commit_sha === sha)
    const files = lines('diff', '--name-only', '--no-renames', parent, sha)
    changes.push({
      sha,
      date: new Date(date),
      title: pull?.title ?? subject,
      number: pull?.number ?? null,
      codes: pull ? meldingen(pull) : [],
      // No files: a merge that left something of main out.
      sensitive: files.some((file) => SENSITIVE.test(file)),
      technical: files.length > 0 && files.every((file) => TECHNICAL.test(file)),
    })
  }
  return changes
}

/** Why a melding may not go live yet, or null when it may. */
function waitsFor(code, changedAt) {
  const request = requests.get(code)
  if (!request) return `${code}: geef het antwoord van get-request mee met --requests`
  const { state, approved_via: via, approved_at: at } = request.approval ?? {}
  if (!['testing', 'te testen', 'done', 'klaar'].includes(String(request.status).toLowerCase())) return `${code}: status ${request.status}`
  if (state !== 'approved') return `${code}: nog niet goedgekeurd`
  if (via !== 'dashboard') return `${code}: alleen door Claude goedgekeurd, Daniël moet nog kijken`
  if (!(new Date(at) > new Date(changedAt.getTime() + ROLLOUT_MINUTES * 60_000))) return `${code}: goedgekeurd vóór de laatste wijziging op de testsite stond`
  return null
}

function judge(changes) {
  const last = new Map()
  for (const { codes, date } of changes) for (const code of codes) last.set(code, date)
  return changes.map((change) => {
    if (approvedPulls.has(change.number)) return { ...change, reasons: [] }
    if (change.codes.length) return { ...change, reasons: change.codes.map((code) => waitsFor(code, last.get(code))).filter(Boolean) }
    return { ...change, reasons: change.technical ? [] : ['geen melding: Daniël keurt het goed in de chat, daarna --approved'] }
  })
}

const name = (change) => `${change.title}${change.number ? ` (#${change.number})` : ''}`
const firstWaiting = (changes) => {
  const index = changes.findIndex((change) => change.reasons.length)
  return index < 0 ? changes.length : index
}

/** The version of a commit on main, counted as vps/scripts/0008-nieuwe-site-bijwerken.sh does. */
function versionOf(sha) {
  const start = git('log', '--first-parent', '-n', '1', '--format=%H', sha, '--', 'VERSION')
  return `${git('show', `${sha}:VERSION`)}.${git('rev-list', '--count', '--first-parent', `${start}..${sha}`)}`
}

/** Meldingen that are live or go there next night, but are not done in the dashboard. */
function printReleased(waiting) {
  const releases = api('pulls?state=closed&base=main&sort=updated&direction=desc&per_page=50')
    .filter((pull) => pull.merged_at && pull.head.ref.startsWith('release/'))
    .sort((a, b) => new Date(b.merged_at) - new Date(a.merged_at))
  const seen = new Set(waiting)
  for (const pull of releases) {
    for (const code of /<!-- release-codes: (.*?) -->/.exec(pull.body ?? '')?.[1].split(', ').filter(Boolean) ?? []) {
      const request = requests.get(code)
      if (seen.has(code) || !request || !['testing', 'te testen'].includes(String(request.status).toLowerCase())) continue
      seen.add(code)
      if (new Date(request.approval?.approved_at ?? NaN) < new Date(pull.merged_at)) console.log(`OP DONE ZETTEN: ${code}, versie ${versionOf(pull.merge_commit_sha)}`)
    }
  }
}

/** What still has to be checked before these changes may go live. */
function unchecked(part) {
  const head = part.at(-1).sha
  const covers = (option) => {
    const commit = options[option]
    if (!/^[0-9a-f]{7,40}$/.test(commit)) return false
    try {
      return isAncestor(head, commit) && isAncestor(commit, DEVELOP)
    } catch {
      return false // Not a commit of this repository.
    }
  }
  const missing = []
  if (!covers('tested')) missing.push(`loop docs/abuse-checks.md na op de testsite, daarna --tested <commit>, ${head.slice(0, 12)} of nieuwer`)
  const large = part.filter((change) => !change.technical).length >= LARGE || part.some((change) => change.sensitive)
  if (large && !covers('audited')) missing.push(`grote release: doe eerst de korte audit uit docs/abuse-checks.md, daarna --audited <commit>, ${head.slice(0, 12)} of nieuwer`)
  const { commit, problems } = checkTestSite()
  if (commit) {
    let runs = false
    try {
      runs = isAncestor(head, commit) && isAncestor(commit, DEVELOP)
    } catch {
      // Not a commit of this repository.
    }
    if (!runs) missing.push(`de testsite draait ${commit}, zonder alles van deze release`)
  }
  return [...missing, ...problems.map((problem) => `testsite: ${problem}`)]
}

/** Only the GitHub proxy of a cloud session has this address. The next run tries again. */
function turnOnAutoMerge(pull) {
  try {
    api(`pulls/${pull.number}/ccr/auto_merge`, 'PUT', { merge_method: 'merge' })
  } catch (error) {
    console.log(`LET OP: auto-merge staat niet aan op ${pull.html_url}: ${error.stderr?.trim() || error.message}`)
  }
}

function openRelease(part) {
  const head = part.at(-1).sha
  const tree = mergeTree(MAIN, head)
  // A commit of its own on top: GitHub counts checks per commit, and that of develop is green before the reviews have run.
  const commit = git('commit-tree', tree, '-p', head, '-p', MAIN, '-m', 'Merge main into the release')
  const branch = `release/${new Date().toISOString().slice(0, 10)}-${commit.slice(0, 9)}`
  git('push', '--quiet', 'origin', `${commit}:refs/heads/${branch}`)
  const visible = part.filter((change) => !change.technical)
  const codes = [...new Set(part.flatMap((change) => change.codes))]
  const list = (heading, items) => (items.length ? `\n## ${heading}\n${items.map((change) => `- ${name(change)}${change.codes.length ? `: ${change.codes.join(', ')}` : ''}`).join('\n')}\n` : '')
  const title = `Release: ${visible.map((change) => change.title).join('; ')}`
  const pull = api('pulls', 'POST', {
    head: branch,
    base: 'main',
    title: title.length > 200 ? `${title.slice(0, 199)}…` : title,
    body:
      `<!-- release-tested: ${git('rev-parse', options.tested)} -->\n<!-- release-codes: ${codes.join(', ')} -->\n<!-- release-approved: ${part.map((change) => change.number).filter((number) => approvedPulls.has(number)).join(', ')} -->\nWhat was approved on the test site, up to commit ${head} of \`develop\`. Merge with a merge commit.\n` +
      list('Approved', visible) +
      list('Technical, goes along', part.filter((change) => change.technical)),
  })
  console.log(`RELEASE GEOPEND: ${pull.html_url}`)
  turnOnAutoMerge(pull)
}

function main() {
  git('fetch', '--quiet', 'origin', '+refs/heads/main:refs/remotes/origin/main', '+refs/heads/develop:refs/remotes/origin/develop')
  const open = api('pulls?state=open&base=main&per_page=100').find((pull) => pull.head.ref.startsWith('release/') && pull.head.repo?.full_name === REPOSITORY)
  // What Daniël approved in the chat is only known to who opened the release, so that is written in it.
  for (const number of /<!-- release-approved: ([\d, ]*) -->/.exec(open?.body ?? '')?.[1].split(',').map(Number) ?? []) if (number) approvedPulls.add(number)
  const changes = judge(readChanges(DEVELOP))
  const ready = changes.slice(0, firstWaiting(changes))
  printReleased(changes.flatMap((change) => change.codes))
  for (const change of changes) if (change.reasons.length) console.log(`WACHT: ${name(change)}: ${change.reasons.join('; ')}`)

  if (open) {
    git('fetch', '--quiet', 'origin', open.head.sha)
    const lost = changes.find((change) => change.reasons.length && isAncestor(change.sha, open.head.sha))
    if (!lost) {
      console.log(`RELEASE STAAT OPEN: ${open.html_url}${open.auto_merge ? '' : ', zonder auto-merge'}`)
      if (options.open && !open.auto_merge && !open.draft) turnOnAutoMerge(open)
      return 0
    }
    console.log(`MOET DICHT: ${open.html_url}, want ${name(lost)} is niet meer goedgekeurd`)
    if (options.open) api(`pulls/${open.number}`, 'PATCH', { state: 'closed' })
    return 3
  }
  if (!ready.some((change) => !change.technical)) {
    console.log(changes.length ? 'NIETS UIT TE BRENGEN: nog niets goedgekeurd, of alleen technisch werk' : 'NIETS UIT TE BRENGEN: main heeft alles van develop')
    return changes.some((change) => change.reasons.length) ? 3 : 0
  }
  if (!mergeTree(MAIN, ready.at(-1).sha)) {
    console.log('CONFLICT: breng main eerst met een pull request naar develop')
    return 3
  }
  for (const change of ready) console.log(`KLAAR: ${name(change)}`)
  const missing = unchecked(ready)
  for (const what of missing) console.log(`EERST NAKIJKEN: ${what}`)
  if (missing.length) return 3
  if (options.open) openRelease(ready)
  else console.log('Met --open wordt dit een release')
  return 0
}

try {
  process.exitCode = main()
} catch (error) {
  console.error(`FOUT: ${error.stderr?.trim() || error.message}`)
  process.exitCode = 1
}
