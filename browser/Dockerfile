FROM mcr.microsoft.com/playwright:v1.64.1-noble
WORKDIR /app
RUN npm install --no-audit --no-fund --save-exact playwright@1.64.1
COPY server.cjs ./server.cjs
USER pwuser
CMD ["xvfb-run", "-a", "node", "server.cjs"]
