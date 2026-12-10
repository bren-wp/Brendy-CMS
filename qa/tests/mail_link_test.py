import sys, pathlib, unittest
from email.message import EmailMessage
from email.headerregistry import Address
sys.path.insert(0,str(pathlib.Path(__file__).resolve().parents[1]/'staging'))
from mail_link import recovery_link, sender_branded
BASE='http://127.0.0.1:49123/'
URL=BASE+'login?login=brendyqaadmin&key=AbC123456789xyz&action=rp'
def msg(text):
    m=EmailMessage();m['From']='qa@example.invalid';m['To']='qa@example.invalid';m['Subject']='Brendy QA';m.set_content(text);return m.as_bytes()
class Recovery(unittest.TestCase):
    def test_valid(self): self.assertEqual(recovery_link(msg('Test\n'+URL+'\n'),BASE,'brendyqaadmin'),URL)
    def test_quoted_printable(self):
        m=EmailMessage();m.set_content(URL,cte='quoted-printable');self.assertEqual(recovery_link(m.as_bytes(),BASE,'brendyqaadmin'),URL)
    def test_foreign(self):
        with self.assertRaises(ValueError): recovery_link(msg(URL.replace('127.0.0.1','example.invalid')),BASE,'brendyqaadmin')
    def test_old_path(self):
        with self.assertRaises(ValueError): recovery_link(msg(URL.replace('/login?','/wp-login.php?')),BASE,'brendyqaadmin')
    def test_wrong_user(self):
        with self.assertRaises(ValueError): recovery_link(msg(URL.replace('brendyqaadmin','other')),BASE,'brendyqaadmin')
    def test_duplicate_key(self):
        with self.assertRaises(ValueError): recovery_link(msg(URL+'&key=second123456'),BASE,'brendyqaadmin')
    def test_ambiguous(self):
        with self.assertRaises(ValueError): recovery_link(msg(URL+'\n'+URL.replace('AbC','xyz')),BASE,'brendyqaadmin')
    def test_missing(self):
        with self.assertRaises(ValueError): recovery_link(msg('no link'),BASE,'brendyqaadmin')
    def test_wrong_port(self):
        with self.assertRaises(ValueError): recovery_link(msg(URL.replace('49123','49124')),BASE,'brendyqaadmin')
    def test_sender_branded(self):
        m=EmailMessage();m['From']=Address(display_name='Brendy:CMS by Brendigo',username='brendy',domain='example.invalid');m.set_content(URL);self.assertTrue(sender_branded(m.as_bytes()))
    def test_sender_legacy(self):
        m=EmailMessage();m['From']='WordPress <wordpress@example.invalid>';m.set_content(URL);self.assertFalse(sender_branded(m.as_bytes()))
    def test_sender_missing(self):
        m=EmailMessage();m.set_content(URL);self.assertFalse(sender_branded(m.as_bytes()))
if __name__=='__main__': unittest.main(verbosity=2)
