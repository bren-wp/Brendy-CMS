#!/usr/bin/env python3
"""Capture two real local PHPMailer messages, without sending to a network."""
import email.policy, os, pathlib, subprocess, tempfile
from email.parser import BytesParser
HERE=pathlib.Path(__file__).resolve().parent
root=pathlib.Path(os.environ['BRENDY_ROOT']).resolve(strict=True)
with tempfile.TemporaryDirectory(prefix='brendy-mail-') as name:
    tmp=pathlib.Path(name);capture=tmp/'latest.eml';script=tmp/'sendmail'
    script.write_text('#!/bin/sh\numask 077\ncat > "'+str(capture)+'"\n');script.chmod(0o700)
    for mode,expected in [('default',('Brendy:CMS by Brendigo','brendy@example.invalid')),('custom',('Custom Site','custom@example.invalid')),('explicit-core',('WordPress','wordpress@example.invalid'))]:
        capture.unlink(missing_ok=True)
        subprocess.run(['php','-d','sendmail_path='+str(script),str(HERE/'mail_core.php'),str(root),str(root/'wp-includes/pluggable.php'),mode],check=True)
        msg=BytesParser(policy=email.policy.default).parsebytes(capture.read_bytes());address=msg['From'].addresses[0]
        if (address.display_name,address.addr_spec)!=expected: raise AssertionError('Unexpected sender '+mode)
        print('PASS',mode,'local PHPMailer sender')
print('TOTAL 3')
