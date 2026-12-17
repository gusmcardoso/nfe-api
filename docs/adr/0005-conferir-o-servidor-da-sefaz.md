# 5. Conferir o certificado do servidor da SEFAZ

**Contexto.** Os servidores da SEFAZ usam certificados da ICP-Brasil, que as distribuições Linux não trazem. A classe de envio da sped-nfe resolve isso desligando a conferência (`CURLOPT_SSL_VERIFYPEER = 0`). Assim, alguém no meio do caminho poderia responder no lugar da SEFAZ.

**Decisão.** O projeto tem a própria classe de envio, `SoapComTls`, com a conferência ligada e a raiz ICP-Brasil v10 incluída no repositório. É um arquivo público, e um teste confere a impressão digital dele.

**Consequências.** Se a SEFAZ passar a usar outra raiz, os envios falham até que ela seja incluída. É o comportamento desejado: parar é melhor do que confiar em qualquer servidor.
