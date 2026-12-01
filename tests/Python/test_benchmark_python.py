"""Exercise the trusted runner with fixed scripts only; generated scripts need Docker."""
import importlib.util
import json
from pathlib import Path
import unittest
import sys
import tempfile
import socket

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('runner', ROOT / 'resources/benchmark_python.py')
runner = importlib.util.module_from_spec(spec)
spec.loader.exec_module(runner)


class PythonBenchmarkTests(unittest.TestCase):
    def test_reference_scripts_match_independent_fixtures(self):
        fixtures = json.loads((ROOT / 'resources/benchmark_python_fixtures.json').read_text())
        scripts = {'py_schedule': 'schedule', 'py_intervals': 'intervals', 'py_ledger': 'ledger'}
        for task, cases in fixtures.items():
            source = (ROOT / f'resources/python/{scripts[task]}.py').read_text()
            for case in cases:
                with self.subTest(task=task, case=case['name']):
                    self.assertEqual(runner.run_case(source, case['input']), {'output': case['expected']})

    def test_invalid_outputs_and_execution_failures(self):
        for script in ['print("not JSON")', 'print("[]\\n[]")', 'raise ValueError("oops")',
                       'print("NaN")', 'print("x" * 100000)', 'this is invalid Python']:
            with self.subTest(script=script):
                self.assertIn('error', runner.run_case(script, {}))

    def test_infinite_loop_is_bounded(self):
        self.assertIn('error', runner.run_case('while True: pass', {}))

    def test_sleep_is_bounded(self):
        self.assertIn('error', runner.run_case('import time; time.sleep(10)', {}))

    def test_stderr_is_not_scored_as_output(self):
        result = runner.run_case('import sys; print("debug", file=sys.stderr); print("[]")', {})
        self.assertEqual(result, {'output': []})


@unittest.skipUnless(sys.platform == 'darwin', 'macOS sandbox-exec is required')
class NativeSandboxTests(unittest.TestCase):
    def test_native_reference_scripts(self):
        fixtures = json.loads((ROOT / 'resources/benchmark_python_fixtures.json').read_text())
        for task, name in [('py_schedule', 'schedule'), ('py_intervals', 'intervals'), ('py_ledger', 'ledger')]:
            for case in fixtures[task]:
                with self.subTest(task=task, case=case['name']):
                    source = (ROOT / f'resources/python/{name}.py').read_text()
                    self.assertEqual(runner.run_case(source, case['input'], native=True),
                                     {'output': case['expected']})

    def test_native_sandbox_denies_files_network_and_subprocesses(self):
        with tempfile.TemporaryDirectory() as directory:
            secret = Path(directory) / 'private.txt'
            secret.write_text('test sentinel')
            scripts = [
                f'open({str(secret)!r}).read()',
                f'open({str(secret)!r}, "w").write("changed")',
                'import subprocess; subprocess.run(["/bin/echo", "escaped"], check=True)',
                'import os; os.fork()',
            ]
            for script in scripts:
                with self.subTest(script=script):
                    self.assertIn('error', runner.run_case(script + '\nprint("true")', {}, native=True))
            self.assertEqual(secret.read_text(), 'test sentinel')
        with socket.socket() as server:
            server.bind(('127.0.0.1', 0))
            server.listen()
            script = f'import socket; socket.create_connection({server.getsockname()!r}); print("true")'
            self.assertIn('error', runner.run_case(script, {}, native=True))


if __name__ == '__main__':
    unittest.main()
