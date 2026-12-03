// Aragem Admin · tailwind.config.js
// Configuração usada para gerar css/output.css (só as classes usadas nas páginas).
//
// Gerar de novo depois de mudar classes nas páginas (dentro da pasta admin/):
//   npx tailwindcss@3.4.17 -i css/input.css -o css/output.css
//
// Os nomes abaixo apontam para as variáveis globais de css/tema.css.

/** @type {import('tailwindcss').Config} */
module.exports = {
  content: ['./*.php', './inc/*.php', './passo-a-passo/**/*.php'],
  theme: {
    extend: {
      fontFamily: {
        titulo: 'var(--fonte-titulo)',
        texto:  'var(--fonte-texto)',
        mono:   'var(--fonte-mono)',
      },
      colors: {
        'marca':         'var(--cor-marca)',
        'marca-escura':  'var(--cor-marca-escura)',
        'foco':          'var(--cor-foco)',
        'escuro':        'var(--cor-escuro)',
        'escuro-realce': 'var(--cor-escuro-realce)',
        'fundo':         'var(--cor-fundo)',
        'texto':         'var(--cor-texto)',
      },
    },
  },
  plugins: [],
};
