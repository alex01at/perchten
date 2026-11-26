// Trennung von Backend-URL und Frontend-Code, wie bei Starforge - für die lokale Entwicklung
// zeigt das auf den PHP-Dev-Server (eigener Port, damit CORS tatsächlich greift statt durch
// Same-Origin maskiert zu werden).
//
// LAN-IP statt 127.0.0.1: die Android-App bündelt www/ direkt in die APK (kein Zugriff auf den
// localhost des Entwicklungsrechners) - ein Handy im selben WLAN erreicht den Dev-Server nur
// über dessen tatsächliche Netzwerk-Adresse. Funktioniert im Browser auf diesem Rechner genauso
// (127.0.0.1 und die eigene LAN-IP sind hier dieselbe Maschine).
window.PERCHTEN_CONFIG = {
    API_BASE_URL: 'http://192.168.1.114:8097/api',
};
