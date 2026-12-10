# Početni uvoz v2.0.2

Status: priprema uvoza; kompletan izvorni kod još nije prenesen na GitHub.

Polazna konsolidirana distribucija: `Brendy-CMS-2.0.2-development-child-theme-compatibility-hr.zip`.

SHA-256: `7430b60937583205c67cb553d993cb3b6c04b212924729cdef3294f63949da86`.

3699 distribucijskih datoteka; 51 kumulativna zamjena u odnosu na RC3. Priloženi lokalni QA zapis navodi uspješan PHP lint 1475/1475, 16 Apache/PHP provjera usmjeravanja i uspješan lokalni QA. Stvarna baza nije verificirana. GitHub CI još nije izvršen.

Uvoziti kompletan CMS u `cms/`, QA alate u `qa/`, a repozitorij koristiti za jedan razvojni PR. Na shared hosting distribuira se sadržaj `cms/`, ne cijeli repozitorij. Uvoz mora sačuvati byte-for-byte integritet polazne distribucije. Ne objavljivati stabilno izdanje prije stvarne produkcijske verifikacije.
