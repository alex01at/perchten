// Trennung von Backend-URL und Frontend-Code, wie bei Starforge - für die lokale Entwicklung
// zeigt das auf den PHP-Dev-Server (eigener Port, damit CORS tatsächlich greift statt durch
// Same-Origin maskiert zu werden).
window.PERCHTEN_CONFIG = {
    API_BASE_URL: 'http://127.0.0.1:8097/api',
};
