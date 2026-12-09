FROM node:24-alpine

WORKDIR /app
RUN addgroup -S app && adduser -S app -G app

COPY package.json ./
COPY src ./src
COPY tests ./tests

USER app
EXPOSE 4001

HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
  CMD wget -qO- http://localhost:4001/health || exit 1

CMD ["node", "src/server.ts"]
