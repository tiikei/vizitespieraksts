# Vizīšu pieraksta sistēma

## Projekta apraksts

Šī ir tīmekļa lietotne, kas paredzēta medicīnas iestādes vizīšu pieraksta organizēšanai. Sistēma ļauj pacientiem pieteikties uz vizītēm, ārstiem pārvaldīt savu darba grafiku, bet administratoriem kontrolēt visu sistēmas darbību.

---

## Izmantotās tehnoloģijas

* React (frontend)
* PHP (backend API)
* MySQL (datubāze)
* Docker (konteinerizācija)

---

## Galvenā funkcionalitāte

* lietotāju reģistrācija un autorizācija
* vizīšu pieteikšana un atcelšana
* ārstu grafiku pārvaldība
* lietotāju pārvaldība (administrators)
* vizīšu pārskats
* slotu sistēma (vizītes tikai noteiktos laika intervālos)

---

## Datu bāze

Datubāze tiek inicializēta automātiski, izmantojot failu:

db/init.sql


Tajā ir definētas visas nepieciešamās tabulas:

* users
* doctors
* appointments
* schedules

---

## Sistēmas palaišana

### Prasības

* instalēts Docker Desktop

---

### Palaišanas komanda

```bash
docker compose up --build


---

### Piekļuve sistēmai

Atver pārlūkā: http://localhost:8080

---

## Demo lietotāji

Administrators:
[admin@clinic.local](mailto:admin@clinic.local) / Admin123!

Ārsts:
[anna.kalnina@clinic.local](mailto:anna.kalnina@clinic.local) / Doctor123!

Pacients:
[ilze.ozola@clinic.local](mailto:ilze.ozola@clinic.local) / Patient123!

---

## Piezīmes

* Sistēma darbojas Docker vidē, tāpēc nav nepieciešama manuāla servera vai datubāzes konfigurēšana.
* Vizīšu pieraksts tiek realizēts, izmantojot slotu sistēmu, kas nodrošina korektu laika izvēli un novērš kļūdainus pierakstus.

---

## Projekta struktūra

```text
frontend/   - React lietotāja saskarne  
backend/    - PHP API  
db/         - datubāzes inicializācija  
docker-compose.yml  
```

---

## Autors

Toms Lauris Kozlovskis
