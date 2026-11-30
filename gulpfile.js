'use strict';

const fs = require('node:fs');
const gulp = require('gulp');
const ghPages = require('gh-pages');

function deployDocs(done) {
  const directory = 'doxygen/dist';
  const files = fs.globSync(directory + '/**/*', { withFileTypes: true });
  if (!files.some(file => file.isFile() || file.isSymbolicLink())) {
    done();
    return;
  }
  ghPages.publish(directory, { repo: 'git@github.com:xpressengine/xe-manual-api.git' }, done);
}

exports['doxygen-deploy'] = deployDocs;
exports.doxygen = deployDocs;
exports.default = function listTasks(done) {
  console.log(gulp.tree().nodes.join('\n'));
  done();
};
