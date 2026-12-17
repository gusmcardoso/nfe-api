# 4. Onde fica o certificado digital

**Contexto.** O certificado A1 assina em nome da empresa. Quem tem o arquivo e a senha emite notas por ela.

**Decisão.**

- O arquivo e a senha ficam fora do repositório e do banco, em uma pasta montada só para leitura e **só no worker**. A API, que recebe requisições, não tem acesso.
- O código depende da interface `CertificateStore`. Na AWS, a implementação trocará o arquivo pelo Secrets Manager.
- As mensagens de erro não levam a senha, e a exceção original não é encadeada: o rastro dela carregaria a senha como argumento.
- A biblioteca precisa gravar a chave em disco para o cURL. Ela vai cifrada e para um `/tmp` que existe só em memória.
- O CI procura certificado, chave e `.env` no histórico inteiro do Git.

**Consequências.** Trocar o certificado é trocar dois arquivos. Se ele vazar, precisa ser revogado na autoridade certificadora: apagar o arquivo não resolve.
