# 3. Resposta perdida: consultar antes de reenviar

**Contexto.** Se a resposta da SEFAZ se perde, a nota pode estar autorizada ou não. Tratar como erro e emitir outra gera duas notas para a mesma venda. A chave de acesso ainda tem 8 dígitos sorteados: montar o XML de novo muda a chave, e a nota original nunca mais é encontrada.

**Decisão.**

1. Número, chave e XML assinado são gravados **antes** do envio. O banco recusa uma nota `assinada` sem eles.
2. Sem resposta, a nota fica `incerta`.
3. O serviço consulta pela chave. Se constar, grava o protocolo. Se não constar (217), reenvia **o mesmo XML**.
4. Se o reenvio voltar como duplicado (204), consulta de novo.

**Consequências.**

- Na consulta, um código desconhecido nunca rejeita a nota, porque ela pode estar autorizada.
- Antes de aceitar a autorização, o protocolo é comparado com o XML guardado, pela chave e pelo resumo criptográfico.
- As esperas crescem de 15 segundos a 30 minutos. No código 656 (consumo indevido), a nota espera 1 hora, porque insistir prolonga o bloqueio.
