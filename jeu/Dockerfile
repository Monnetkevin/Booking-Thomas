# Quiz du réveillon : serveur Node (pages, WebSocket, médias). Contenu et état dans /donnees.
FROM node:22-alpine

ENV NODE_ENV=production
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --omit=dev && npm cache clean --force

COPY serveur ./serveur
COPY public ./public
COPY contenu/questions.exemple.json ./contenu/
COPY outils ./outils

RUN mkdir -p /donnees && chown node:node /donnees
USER node
ENV DONNEES=/donnees PORT=3000
EXPOSE 3000

HEALTHCHECK --interval=30s --timeout=3s --retries=3 CMD wget -qO- http://127.0.0.1:3000/sante || exit 1
CMD ["node", "serveur/index.js"]
