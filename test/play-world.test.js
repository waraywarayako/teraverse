import test from 'node:test';
import assert from 'node:assert/strict';
import { workerPose } from '../server/public/play-world.js';

const started = Date.parse('2026-12-22T10:00:00+00:00');
const worker = {
  slot: 1,
  state: 'busy',
  activity: 'growing-wheat',
  job: {
    startedAtUtc: '2026-12-22T10:00:00+00:00',
    readyAtUtc: '2026-12-22T10:10:00+00:00',
  },
};

test('worker movement follows the saved job window and stops at server ready time', () => {
  const idle = workerPose({ slot: 1, state: 'idle', job: null }, started);
  const walking = workerPose(worker, started + 15_000);
  const working = workerPose(worker, started + 300_000);
  const ready = workerPose({ ...worker, activity: 'ready' }, started + 600_000);

  assert.equal(idle.phase, 'idle');
  assert.equal(walking.phase, 'walking to field');
  assert.ok(walking.x > idle.x);
  assert.equal(working.phase, 'growing wheat');
  assert.equal(ready.phase, 'ready to collect');
  assert.equal(workerPose({ ...worker, activity: 'waiting-for-space' }, started + 600_000).phase, 'waiting for space');
});

test('carry animation is only a presentation of a server-confirmed transition', () => {
  const returning = workerPose({ slot: 1, state: 'idle', job: null }, started, 0.5);
  assert.equal(returning.phase, 'carrying');
  assert.ok(returning.x > 0.26 && returning.x < 0.60);
});
