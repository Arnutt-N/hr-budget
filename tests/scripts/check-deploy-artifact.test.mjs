import { test } from 'node:test'
import assert from 'node:assert/strict'
import { mkdtempSync, mkdirSync, writeFileSync, copyFileSync, rmSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join, resolve } from 'node:path'
import { execFileSync, spawnSync } from 'node:child_process'

const checker = resolve(import.meta.dirname, '../../scripts/check-deploy-artifact.mjs')

function writeBundle(app, assetBase, apiBase, routerBase = assetBase) {
  mkdirSync(join(app, 'assets'), { recursive: true })
  writeFileSync(join(app, 'index.html'), `<script src="${assetBase}assets/index-test.js"></script>`)
  writeFileSync(join(app, 'assets/index-test.js'), `"${apiBase}"; "${routerBase}"`)
}

test('checks each pushed commit with the production bases', () => {
  const repo = mkdtempSync(join(tmpdir(), 'deploy-check-'))
  const git = (...args) => execFileSync('git', args, { cwd: repo, encoding: 'utf8', stdio: 'pipe' }).trim()
  const run = (...args) => spawnSync(process.execPath, [join(repo, 'scripts/check-deploy-artifact.mjs'), ...args], { cwd: repo, encoding: 'utf8' })
  try {
    git('init', '-q')
    mkdirSync(join(repo, 'scripts'), { recursive: true })
    copyFileSync(checker, join(repo, 'scripts/check-deploy-artifact.mjs'))
    const app = join(repo, 'public/app')
    writeBundle(app, '/hr-budget/public/app/', '/hr-budget/public')
    git('add', 'public/app')
    git('-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', 'commit', '-qm', 'valid')
    const valid = git('rev-parse', 'HEAD')
    git('rm', '-q', 'public/app/assets/index-test.js')
    git('-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', 'commit', '-qm', 'missing asset')
    const invalid = git('rev-parse', 'HEAD')
    writeBundle(app, '/hr-budget/public/app/', '/hr-budget/public')

    assert.equal(run().status, 0, 'working tree is valid')
    assert.equal(run('--git', valid).status, 0, 'valid commit passes')
    assert.notEqual(run('--git', invalid).status, 0, 'untracked asset cannot repair a commit')
    assert.notEqual(run('--git', valid, invalid).status, 0, 'every pushed commit is checked')
    assert.notEqual(run('--git', valid, 'not-a-sha').status, 0, 'invalid object IDs are rejected')

    writeBundle(app, '/hr_budget/public/app/', '/hr_budget/public')
    git('add', 'public/app')
    git('-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', 'commit', '-qm', 'Laragon bundle')
    const local = git('rev-parse', 'HEAD')
    assert.equal(run('--git', local).status, 1, 'local bundles cannot pass the production gate')
    assert.equal(run('--git', valid, '--local').status, 1, 'the local flag cannot override the Git gate')
    const localCheck = run('--local')
    assert.equal(localCheck.status, 0, localCheck.stderr)
    assert.equal(run().status, 1, 'local mode must be explicit')
  } finally {
    rmSync(repo, { recursive: true, force: true })
  }
})

test('Laragon worktree mode requires a matching asset, API and router base', () => {
  const app = mkdtempSync(join(tmpdir(), 'deploy-check-'))
  const run = (...args) => spawnSync(process.execPath, [checker, ...args], { encoding: 'utf8' })
  const assetBase = '/hr_budget/public/app/'
  const apiBase = '/hr_budget/public'
  try {
    writeBundle(app, assetBase, apiBase)
    const valid = run('--local', app)
    assert.equal(valid.status, 0, valid.stderr)
    assert.equal(run('--local', '--git').status, 1, 'local mode only accepts a worktree directory')

    for (const [assets, api, router, message] of [
      ['/hr-budget/public/app/', apiBase, assetBase, /invalid local asset URL/],
      ['/other/public/app/', apiBase, assetBase, /invalid local asset URL/],
      [assetBase, '/hr-budget/public', assetBase, /wrong API or router base/],
      [assetBase, '/hr_budget/public/', assetBase, /wrong API or router base/],
      [assetBase, apiBase, '/hr-budget/public/app/', /wrong API or router base/],
      [assetBase, apiBase, '/hr_budget/public/app/other/', /wrong API or router base/],
    ]) {
      writeBundle(app, assets, api, router)
      const invalid = run('--local', app)
      assert.equal(invalid.status, 1)
      assert.match(invalid.stderr, message)
    }
  } finally {
    rmSync(app, { recursive: true, force: true })
  }
})

test('pre-push rejects main in any update including deletion', () => {
  const zero = '0'.repeat(40)
  const sha = '1'.repeat(40)
  const hook = resolve('.githooks/pre-push')
  const run = input => spawnSync('sh', [hook], { input, encoding: 'utf8' })
  const deletion = run(`(delete) ${zero} refs/heads/main ${sha}\n`)
  assert.notEqual(deletion.status, 0)
  assert.match(deletion.stderr, /Direct push to main is blocked/)
  const multiple = run(`refs/heads/other ${sha} refs/heads/other ${zero}\nrefs/heads/main ${sha} refs/heads/feature ${zero}\n`)
  assert.notEqual(multiple.status, 0)
  assert.match(multiple.stderr, /Direct push to main is blocked/)
})
