import { execFileSync } from 'node:child_process';

const commands = [
  ['Node', 'node', ['--version']],
  ['npm', 'npm', ['--version']],
  ['Git', 'git', ['--version']],
  ['PHP', 'php', ['--version']],
  ['Composer', 'composer', ['--version']],
  ['MySQL CLI', 'mysql', ['--version']],
  ['Redis', 'redis-server', ['--version']]
];
for (const [name, command, args] of commands) {
  try {
    const executable = process.platform === 'win32' && ['npm', 'composer'].includes(command) ? 'cmd.exe' : command;
    const execArgs = executable === 'cmd.exe' ? ['/d', '/c', command, ...args] : args;
    const version = execFileSync(executable, execArgs, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).split(/\r?\n/)[0];
    console.log(`${name}: ${version}`);
  } catch {
    console.log(`${name}: unavailable on PATH`);
  }
}
console.log('iOS packaging requires macOS/Xcode; this environment check does not validate it.');
