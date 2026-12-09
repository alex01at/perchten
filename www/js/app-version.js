// ALPHA-ONLY, siehe "Vor Play-Store-Release entfernen" in docs/ANDROID.md - gehört zum
// APK-Update-Hinweis (update-check.js). Vor jedem APK-Build von Hand auf denselben Wert wie
// android/app/build.gradle's versionCode setzen (gleiches manuelle Vorgehen wie der bestehende
// config.js-Tausch vor dem Build) - die APK friert www/ zum Build-Zeitpunkt ein, dieser Wert
// spiegelt danach zuverlässig "mit welchem Stand wurde DIESE APK gebaut".
window.PERCHTEN_APP_VERSION_CODE = 2;
