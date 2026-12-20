#!/usr/bin/env bash
# AWS Lambda: servicio de documentos (PDF/DOCX → texto), la parte del producto que corre en la segunda nube.
# Misma aplicación FastAPI que en Cloud Run, con Lambda Web Adapter; se expone con una Function URL y exige su
# X-Api-Key (la guarda Secret Manager de Google; aquí se pasa como variable cifrada de la función).
# Lo ejecuta el flujo «nube · despliegue» con el rol talentcloud-github-despliegue.
#   IMAGEN=<uri en ECR con etiqueta> ./lambda.sh      (escribe url=<Function URL> en $GITHUB_OUTPUT)
source "$(dirname "$0")/comun.sh"

: "${IMAGEN:?Falta IMAGEN (uri de la imagen en ECR)}"
aw() { aws --region "$AWS_REGION" "$@"; }
CUENTA=$(aw sts get-caller-identity --query Account --output text)
ocultar "$CUENTA"
ROL="arn:aws:iam::${CUENTA}:role/${AWS_LAMBDA_ROL}"

# La clave viaja en un archivo temporal (no en la línea de comandos) y se borra al terminar.
ENTORNO=$(mktemp)
trap 'rm -f "$ENTORNO"' EXIT
CLAVE=$(gc secrets versions access latest --secret=clave-documentos-aws)
ocultar "$CLAVE"
CLAVE="$CLAVE" python3 - "$ENTORNO" <<'EOF'
import json, os, sys
json.dump({"Variables": {"DOCUMENTOS_API_KEY": os.environ["CLAVE"], "AWS_LWA_READINESS_CHECK_PATH": "/health"}},
          open(sys.argv[1], "w"))
EOF
unset CLAVE

if existe aw lambda get-function --function-name "$AWS_LAMBDA"; then
  paso "Lambda: nueva imagen"
  cambiar aw lambda update-function-code --function-name "$AWS_LAMBDA" --image-uri "$IMAGEN" --output text --query FunctionArn
  cambiar aw lambda wait function-updated-v2 --function-name "$AWS_LAMBDA"
  cambiar aw lambda update-function-configuration --function-name "$AWS_LAMBDA" --memory-size 1024 --timeout 30 \
    --environment "file://$ENTORNO" --output text --query FunctionArn
  cambiar aw lambda wait function-updated-v2 --function-name "$AWS_LAMBDA"
else
  paso "Lambda: creación (1 024 MB, 30 s, x86_64)"
  cambiar aw lambda create-function --function-name "$AWS_LAMBDA" --package-type Image --code "ImageUri=$IMAGEN" \
    --role "$ROL" --memory-size 1024 --timeout 30 --architectures x86_64 \
    --environment "file://$ENTORNO" --tags proyecto=talentcloud,componente=documentos \
    --output text --query FunctionArn
  cambiar aw lambda wait function-active-v2 --function-name "$AWS_LAMBDA"
fi

paso "Function URL (HTTPS; la protege la X-Api-Key del servicio)"
if ! existe aw lambda get-function-url-config --function-name "$AWS_LAMBDA"; then
  cambiar aw lambda create-function-url-config --function-name "$AWS_LAMBDA" --auth-type NONE --output text --query FunctionUrl
fi
POLITICA=$(aw lambda get-policy --function-name "$AWS_LAMBDA" --query Policy --output text 2>/dev/null || echo "")
if ! grep -q '"Sid":"url-publica"' <<<"$POLITICA"; then
  cambiar aw lambda add-permission --function-name "$AWS_LAMBDA" --statement-id url-publica \
    --action lambda:InvokeFunctionUrl --principal '*' --function-url-auth-type NONE --output text --query Statement
fi
# Desde 2025 una Function URL pública pide además lambda:InvokeFunction limitado a la URL.
if ! grep -q '"Sid":"url-invocacion"' <<<"$POLITICA"; then
  cambiar aw lambda add-permission --function-name "$AWS_LAMBDA" --statement-id url-invocacion \
    --action lambda:InvokeFunction --principal '*' --invoked-via-function-url --output text --query Statement \
    || info "La CLI no admite --invoked-via-function-url; no hace falta en esta cuenta."
fi

URL=$(aw lambda get-function-url-config --function-name "$AWS_LAMBDA" --query FunctionUrl --output text 2>/dev/null || echo "")
info "URL: $URL"
[ -n "${GITHUB_OUTPUT:-}" ] && echo "url=${URL%/}" >> "$GITHUB_OUTPUT"
