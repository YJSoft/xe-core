'use strict';

const { execFileSync } = require('node:child_process');
const path = require('node:path');
const CleanCSS = require('clean-css');
const grunt = require('grunt');

require('../../Gruntfile.js')(grunt);

const destinations = new Set();
const mappings = [];
for (const task of ['concat', 'uglify', 'cssmin']) {
  const targets = grunt.config.get(task);
  for (const [name, target] of Object.entries(targets)) {
    if (name === 'options') continue;
    const options = { ...targets.options, ...target.options };
    for (const file of grunt.task.normalizeMultiTaskFiles(target, name)) {
      destinations.add(file.dest);
      mappings.push({ task, file, options });
    }
  }
}

function inputsChanged(base) {
  const diff = execFileSync('git', ['diff', '--no-renames', '--name-only', '-z', base, 'HEAD', '--'], {
    encoding: 'utf8',
  });
  const changed = diff.split('\0').filter(file => file && !destinations.has(file));
  if (!changed.length) return false;
  const buildFiles = [
    'Gruntfile.js', 'package.json', 'package-lock.json',
    '.github/scripts/minify.js', '.github/workflows/minify.yml',
  ];
  if (buildFiles.some(file => changed.includes(file))) return true;
  if (mappings.some(({ file }) => grunt.file.match(file.orig.src, changed).length)) return true;

  // CleanCSS also reads local @imports, including already-minified vendor CSS.
  return mappings.some(({ task, file, options }) => {
    if (task !== 'cssmin') return false;
    const css = new CleanCSS({ level: 0, inline: options.inline }).minify(file.src);
    if (css.errors.length) throw new Error(css.errors.join('\n'));
    return css.inlinedStylesheets.some(source => changed.includes(path.relative(process.cwd(), source)));
  });
}

const base = process.argv[2];
if (base && !inputsChanged(base)) {
  console.log('No Grunt minify inputs changed.');
} else {
  execFileSync(process.execPath, [require.resolve('grunt/bin/grunt'), 'minify'], { stdio: 'inherit' });
  execFileSync('git', ['--literal-pathspecs', 'add', '--', ...destinations], { stdio: 'inherit' });
}
