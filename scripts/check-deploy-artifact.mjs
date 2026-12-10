import { readFileSync, existsSync } from 'node:fs'
import { resolve } from 'node:path'
import { execFileSync, spawn } from 'node:child_process'

const root = resolve(import.meta.dirname, '..')
const PRODUCTION_BASES = { assetBase: '/hr-budget/public/app/', apiBase: '/hr-budget/public' }
const LARAGON_BASES = { assetBase: '/hr_budget/public/app/', apiBase: '/hr_budget/public' }
const [mode, ...args] = process.argv.slice(2)

function check(read, exists, { assetBase, apiBase }, label) {
  const html = read('index.html')
  const refs = [...html.matchAll(/\b(?:src|href)\s*=\s*["']([^"']+)["']/gi)].map(m => m[1])
  const local = refs.filter(ref => !/^https:\/\//i.test(ref))
  if (!local.length || local.some(ref => !ref.startsWith(assetBase) || ref.includes('..'))) {
    throw new Error('Deploy HTML contains an invalid local asset URL')
  }
  for (const ref of local) {
    if (!exists(ref.slice(assetBase.length))) {
      throw new Error('Deploy asset is missing: ' + ref)
    }
  }
  const entry = local.find(ref => /\/assets\/index-[^/]+\.js$/.test(ref))
  if (!entry) throw new Error('Deploy entry script was not found')
  const js = read(entry.slice(assetBase.length))
  if (![assetBase, apiBase].every(base => js.includes(`"${base}"`) || js.includes(`'${base}'`))) {
    throw new Error('Deploy entry has the wrong API or router base')
  }

  // Walk every chunk the entry (and its chunks) statically import or lazily
  // import, so a build that references a missing split chunk fails here
  // instead of at the user's first navigation (M10).
  const assetPrefix = assetBase + 'assets/'
  const seen = new Set([entry])
  const queue = [entry]
  while (queue.length) {
    const ref = queue.pop()
    const file = ref.slice(assetBase.length)
    const source = read(file)
    // Static `from"./x.js"` / `import"./x.js"` and `import("./x.js")` forms.
    for (const m of source.matchAll(/(?:from|import)\s*\(?\s*["']\.\/([^"']+\.js)["']/g)) {
      const child = assetPrefix + m[1]
      if (seen.has(child)) continue
      seen.add(child)
      if (!exists(child.slice(assetBase.length))) {
        throw new Error(`Deploy chunk referenced by ${file} is missing: ${child}`)
      }
      queue.push(child)
    }
  }
  console.log(`Deploy asset URLs, files, transitive chunks, router base and API base are valid (${label})`)
}

async function checkGit(read, exists, { assetBase, apiBase }, label) {
  const html = await read('index.html')
  const refs = [...html.matchAll(/\b(?:src|href)\s*=\s*["']([^"']+)["']/gi)].map(m => m[1])
  const local = refs.filter(ref => !/^https:\/\//i.test(ref))
  if (!local.length || local.some(ref => !ref.startsWith(assetBase) || ref.includes('..'))) {
    throw new Error('Deploy HTML contains an invalid local asset URL')
  }
  for (const ref of local) {
    if (!(await exists(ref.slice(assetBase.length)))) {
      throw new Error('Deploy asset is missing: ' + ref)
    }
  }
  const entry = local.find(ref => /\/assets\/index-[^/]+\.js$/.test(ref))
  if (!entry) throw new Error('Deploy entry script was not found')
  const js = await read(entry.slice(assetBase.length))
  if (![assetBase, apiBase].every(base => js.includes(`"${base}"`) || js.includes(`'${base}'`))) {
    throw new Error('Deploy entry has the wrong API or router base')
  }
  const assetPrefix = assetBase + 'assets/'
  const seen = new Set([entry])
  const queue = [entry]
  while (queue.length) {
    const ref = queue.pop()
    const file = ref.slice(assetBase.length)
    const source = await read(file)
    for (const m of source.matchAll(/(?:from|import)\s*\(?\s*["']\.\/([^"']+\.js)["']/g)) {
      const child = assetPrefix + m[1]
      if (seen.has(child)) continue
      seen.add(child)
      if (!(await exists(child.slice(assetBase.length)))) {
        throw new Error(`Deploy chunk referenced by ${file} is missing: ${child}`)
      }
      queue.push(child)
    }
  }
  console.log(`Deploy asset URLs, files, transitive chunks, router base and API base are valid (${label})`)
}

if (mode === '--git') {
  if (!args.length) throw new Error('Expected at least one Git commit')
  if (args.some(ref => !/^(?:[0-9a-f]{40}|[0-9a-f]{64})$/i.test(ref))) {
    throw new Error('Invalid Git object ID')
  }
  for (const ref of new Set(args)) {
    const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] })
    const commit = git('rev-parse', '--verify', `${ref}^{commit}`).trim()
    const object = file => `${commit}:public/app/${file}`

    // One `git cat-file --batch` process serves every read/exists probe;
    // the previous per-file spawn cost ~190 git processes (~2 min) on
    // Windows. Requests run sequentially in call order.
    const batch = spawn('git', ['cat-file', '--batch'], { cwd: root })
    batch.stdin.setEncoding('utf8')
    let buffer = Buffer.alloc(0)
    let pending = null
    function pump() {
      if (!pending) return
      const nl = buffer.indexOf(0x0a)
      if (nl === -1) return
      const header = buffer.subarray(0, nl).toString('utf8')
      if (header.endsWith(' missing')) {
        buffer = buffer.subarray(nl + 1)
        const done = pending
        pending = null
        done(null)
        return
      }
      const size = Number(header.slice(header.lastIndexOf(' ') + 1))
      if (buffer.length < nl + 1 + size + 1) return
      const content = buffer.subarray(nl + 1, nl + 1 + size).toString('utf8')
      buffer = buffer.subarray(nl + 1 + size + 1)
      const done = pending
      pending = null
      done(content)
    }
    batch.stdout.on('data', chunk => {
      buffer = Buffer.concat([buffer, chunk])
      pump()
    })
    batch.stderr.on('data', () => {})
    function query(objectId) {
      return new Promise((resolveQuery, rejectQuery) => {
        pending = resolveQuery
        batch.stdin.write(objectId + '\n', err => { if (err) rejectQuery(err) })
      })
    }
    const read = file => query(object(file))
    const exists = async file => (await query(object(file))) !== null
    try {
      await checkGit(read, exists, PRODUCTION_BASES, commit)
    } finally {
      batch.stdin.end()
      batch.kill()
    }
  }
} else {
  const isLocal = mode === '--local'
  const [appPath, ...extra] = isLocal ? args : [mode, ...args]
  if (extra.length || appPath?.startsWith('-')) {
    throw new Error('Usage: check-deploy-artifact.mjs [--local] [app-dir] | --git <commit>...')
  }
  const appDir = resolve(root, appPath ?? 'public/app')
  check(
    file => readFileSync(resolve(appDir, file), 'utf8'),
    file => existsSync(resolve(appDir, file)),
    isLocal ? LARAGON_BASES : PRODUCTION_BASES,
    appDir,
  )
}
