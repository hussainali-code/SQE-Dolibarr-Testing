// Reads KEY=VALUE pairs from the repo-root .env (real environment variables win).
const fs = require('fs');
const path = require('path');

function loadEnv() {
  const file = path.resolve(__dirname, '../../../../.env');
  const out = {};
  if (fs.existsSync(file)) {
    for (const raw of fs.readFileSync(file, 'utf8').split(/\r?\n/)) {
      const line = raw.trim();
      if (!line || line.startsWith('#') || !line.includes('=')) continue;
      const i = line.indexOf('=');
      out[line.slice(0, i).trim()] = line.slice(i + 1).split('#')[0].trim();
    }
  }
  return { ...out, ...process.env };
}

module.exports = { loadEnv };
