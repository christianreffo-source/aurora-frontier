#!/bin/bash
# Pubblica il redirect aurorafrontier.web.app -> gioco su GitHub Pages
cd "$(dirname "$0")"
npx --yes firebase-tools login
npx --yes firebase-tools deploy --only hosting
