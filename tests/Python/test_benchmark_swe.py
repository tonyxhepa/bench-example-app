"""Exercise the trusted patch runner with repository-owned patches and tests only."""

import importlib.util
from pathlib import Path
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('swe_runner', ROOT / 'resources/benchmark_swe.py')
runner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(runner)

TASKS = {'swe_retry': 'retry.py', 'swe_cart': 'cart.py'}


def payload(task, patch=None):
    base = ROOT / 'resources/swe' / task
    return {
        'patch': (base / 'solution.patch').read_text() if patch is None else patch,
        'repo': {name: (base / 'repo' / name).read_text() for name in [TASKS[task]]},
        'tests': (base / 'tests.py').read_text(),
    }


class PatchRunnerTests(unittest.TestCase):
    def test_reference_patches_pass_every_hidden_test(self):
        for task in TASKS:
            with self.subTest(task=task):
                result = runner.run_case(payload(task))
                self.assertNotIn('error', result)
                self.assertTrue(result['results'])
                self.assertTrue(all(case['passed'] for case in result['results']))

    def test_an_unfixed_repository_fails_hidden_tests(self):
        docstring_only = ('--- a/cart.py\n+++ b/cart.py\n@@ -1,4 +1,4 @@\n'
                          '-"""Minimal shopping cart used by the benchmark task."""\n'
                          '+"""A different docstring."""\n \n'
                          ' from dataclasses import dataclass\n \n')
        result = runner.run_case(payload('swe_cart', docstring_only))
        self.assertTrue(any(not case['passed'] for case in result['results']))

    def test_unsafe_and_malformed_patches_are_rejected(self):
        cases = {
            'empty': '',
            'no diff': 'Here is the fix: change the loop.',
            'traversal': '--- a/../secret\n+++ b/../secret\n@@ -1 +1 @@\n-old\n+new\n',
            'absolute': '--- /etc/passwd\n+++ /etc/passwd\n@@ -1 +1 @@\n-old\n+new\n',
            'hidden tests': '--- a/test_task.py\n+++ b/test_task.py\n@@ -1 +1 @@\n-old\n+new\n',
            'missing file': '--- a/absent.py\n+++ b/absent.py\n@@ -1 +1 @@\n-old\n+new\n',
            'wrong context': '--- a/cart.py\n+++ b/cart.py\n@@ -1 +1 @@\n-not the docstring\n+new\n',
            'count mismatch': '--- a/cart.py\n+++ b/cart.py\n@@ -1,3 +1,3 @@\n-old\n+new\n',
            'oversized': 'x' * (runner.MAX_PATCH + 1),
        }
        for name, patch in cases.items():
            with self.subTest(case=name):
                with self.assertRaises(runner.PatchError):
                    runner.run_case(payload('swe_cart', patch))

    def test_patch_can_add_and_delete_files(self):
        added = runner.apply_patch('--- /dev/null\n+++ b/extra.py\n@@ -0,0 +1 @@\n+value = 3\n',
                                   {'base.py': 'x = 1\n'})
        self.assertEqual(added, {'base.py': 'x = 1\n', 'extra.py': 'value = 3\n'})
        removed = runner.apply_patch('--- a/extra.py\n+++ /dev/null\n@@ -1 +0,0 @@\n-value = 3\n',
                                    added)
        self.assertEqual(removed, {'base.py': 'x = 1\n'})

    def test_hidden_tests_are_discovered_by_name(self):
        data = payload('swe_retry')
        ids = runner.test_ids(data['tests'])
        self.assertEqual(len(ids), 5)
        self.assertTrue(all(name.startswith('test_task.RetryTests.') for name in ids))


@unittest.skipUnless(sys.platform == 'darwin', 'macOS sandbox-exec is required')
class NativeSandboxTests(unittest.TestCase):
    def test_native_reference_patches(self):
        for task in TASKS:
            with self.subTest(task=task):
                result = runner.run_case(payload(task), native=True)
                self.assertTrue(all(case['passed'] for case in result['results']))

    def test_native_sandbox_denies_outside_files_and_subprocesses(self):
        with tempfile.TemporaryDirectory() as outside:
            secret = Path(outside, 'secret.txt')
            secret.write_text('sentinel')
            tests = '''import subprocess
import unittest

class SandboxTests(unittest.TestCase):
    def test_outside_file(self):
        self.assertEqual(open({!r}).read(), 'sentinel')

    def test_subprocess(self):
        self.assertEqual(subprocess.run(['/bin/echo', 'escaped']).returncode, 0)
'''.format(str(secret))
            data = {**payload('swe_cart'), 'tests': tests}
            results = runner.run_case(data, native=True)['results']
            self.assertEqual([case['passed'] for case in results], [False, False])
            self.assertEqual(secret.read_text(), 'sentinel')


if __name__ == '__main__':
    unittest.main()
