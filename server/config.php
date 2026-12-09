<?php
// Configurazione di Aurora Frontier (server)
// Modifica questi valori con un editor di testo prima o dopo il caricamento.

// Chi può registrarsi. Metti false per chiudere le nuove registrazioni.
const AF_ALLOW_REGISTER = true;

// Codice d'invito: se non è vuoto, serve per registrarsi (utile per giocare solo con gli amici).
// Esempio: const AF_INVITE_CODE = 'dojo2026';
const AF_INVITE_CODE = '';

// Numero massimo di account.
const AF_MAX_USERS = 300;

// Dimensione massima di un salvataggio (byte).
const AF_SAVE_MAX = 262144;

// Cartella dei dati (account, salvataggi, sessioni). Deve essere scrivibile dal server.
// Consigliato: una cartella FUORI dalla parte pubblica del sito, ad esempio
//   const AF_DATA_DIR = '/home/utente/af_data';
// Se resta null usa la sottocartella "data" accanto a questo file (protetta da .htaccess).
const AF_DATA_DIR = null;

// ---- Universo condiviso (mercato, taglie, bacheca e chat comuni a tutti i giocatori) ----
// false = solo giocatore singolo (account e salvataggi sul server restano attivi).
// Mettilo a true quando vorrai attivare il multiplayer.
const AF_SHARED = false;

// ---- Multiplayer in tempo reale (server Node su Render) ----
// Indirizzo del server WebSocket, ad esempio 'wss://aurora-frontier-ws.onrender.com'.
// Lascialo vuoto ('') per disattivare i piloti in tempo reale.
const AF_WS_URL = '';

// Segreto condiviso con il server Node: deve essere IDENTICO alla variabile WS_SECRET impostata su Render.
// Non condividerlo e non pubblicare questo file.
const AF_WS_SECRET = '';
