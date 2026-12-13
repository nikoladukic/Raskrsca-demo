# Raskršća

## Lokalni pregled bloga

Potrebni su Node.js i PHP 8.1 ili noviji. Pokrenite `npm install`, zatim u odvojenim terminalima `npm run dev` i `npm run dev:api`.

- Javni blog je na `http://127.0.0.1:5173/blog`.
- Uredništvo je na `http://127.0.0.1:5173/urednistvo`.
- Lokalni nalog napravite komandom `php tools/blog-owner.php vlasnica@example.com`. Komanda ispisuje generisanu lozinku. Ako istu komandu pokrenete ponovo za isti mejl, menja se lozinka i prekidaju postojeće sesije tog naloga.

Lokalne naloge, objave i slike server čuva u ignorisanom direktorijumu `.raskrsca-blog`. Primeri članaka su u `blog-content.js` i u produkciji ih možete ukloniti iz tog fajla pre izgradnje.

## Netlify demo

Za ručni deploy pokrenite `npm run build:netlify` i prevucite ceo folder `dist-netlify` u **Deploys** postojećeg Netlify sajta. Folder uključuje Netlify pravila za direktno otvaranje bloga i pojedinačnih članaka. Za deploy iz Git repozitorijuma Netlify koristi podešavanja iz `netlify.toml`.

Ova verzija prikazuje primere članaka. Za prijavu i objavljivanje koristite PHP verziju opisanu ispod.

## Postavljanje pune verzije na PHP hosting

1. Pokrenite `npm run build` i kopirajte sadržaj direktorijuma `dist` u koren sajta (na primer `public_html`), uključujući skriveni fajl `.htaccess`. Hosting treba da izvršava PHP 8.1+, podržava pravila `.htaccess` i ima aktivan HTTPS. Za fotografije do 4 MB podesite `upload_max_filesize` na bar 5 MB i `post_max_size` na bar 6 MB.
2. Napravite zaseban nalog za svaku vlasnicu komandom `php tools/blog-owner.php vlasnica@example.com /home/KORISNIK/.raskrsca-blog`. Ako je koren sajta `/home/KORISNIK/public_html`, server podrazumevano koristi taj privatni direktorijum. Za drugačiju lokaciju možete podesiti apsolutnu putanju preko promenljive `RASKRSCA_BLOG_STORAGE`.
3. Ako naloge pripremate lokalno, napravite ih u posebnom direktorijumu za produkciju i preko cPanela prenesite samo njegov `owners.json` u privatni direktorijum hostinga. Privatni direktorijum treba da bude izvan javnog korena i dostupan PHP procesu. Lozinke predajte vlasnicama pojedinačno.
4. Otvorite direktno `/blog` i `/urednistvo` preko HTTPS-a, proverite prijavu i objavu. Uključite privatni direktorijum u redovne rezervne kopije jer sadrži tekstove, fotografije i naloge.
