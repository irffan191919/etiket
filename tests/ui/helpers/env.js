// Finds the PHP binary and runs a script in tests/ui with it.
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

function phpBinary() {
  if (process.env.ETIKET_PHP && fs.existsSync(process.env.ETIKET_PHP)) return process.env.ETIKET_PHP;
  const laragon = 'C:/laragon/bin/php';
  if (fs.existsSync(laragon)) {
    const dirs = fs.readdirSync(laragon).filter(d => fs.existsSync(path.join(laragon, d, 'php.exe'))).sort().reverse();
    if (dirs.length) return path.join(laragon, dirs[0], 'php.exe');
  }
  return 'php';
}

function php(args) {
  const out = execFileSync(phpBinary(), args, { cwd: path.resolve(__dirname, '..'), encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] });
  process.stdout.write(out);
  return out;
}

module.exports = { php, phpBinary };
