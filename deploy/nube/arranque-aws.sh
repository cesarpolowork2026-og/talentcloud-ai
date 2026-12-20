#!/usr/bin/env bash
# Arranque de AWS: se ejecuta UNA vez, en local, con la sesión de administrador de la cuenta (aws login).
# Deja lo que GitHub Actions no puede crearse a sí mismo:
#   1. El proveedor OIDC de GitHub y el rol talentcloud-github-despliegue (sin claves de acceso): solo lo puede
#      asumir este repositorio desde su entorno «produccion», y solo publica la imagen y actualiza la Lambda.
#   2. El repositorio ECR de la imagen (con escaneo y limpieza) y el rol de ejecución de la Lambda (solo registros).
# La función Lambda la crea y actualiza el flujo de despliegue.
#   SECO=1 ./arranque-aws.sh   -> muestra lo que haría sin cambiar nada
source "$(dirname "$0")/comun.sh"

aw() { aws --region "$AWS_REGION" "$@"; }
CUENTA=$(aw sts get-caller-identity --query Account --output text)
ocultar "$CUENTA"

paso "Proveedor OIDC de GitHub"
OIDC_ARN="arn:aws:iam::${CUENTA}:oidc-provider/token.actions.githubusercontent.com"
asegurar "proveedor OIDC" "aw iam get-open-id-connect-provider --open-id-connect-provider-arn $OIDC_ARN" -- \
  aw iam create-open-id-connect-provider --url https://token.actions.githubusercontent.com \
  --client-id-list sts.amazonaws.com

paso "Repositorio ECR (escaneo al publicar; conserva las 10 imágenes más recientes)"
asegurar "ECR $AWS_ECR_REPO" "aw ecr describe-repositories --repository-names $AWS_ECR_REPO" -- \
  aw ecr create-repository --repository-name "$AWS_ECR_REPO" --image-scanning-configuration scanOnPush=true \
  --image-tag-mutability IMMUTABLE --tags Key=proyecto,Value=talentcloud
cambiar aw ecr put-lifecycle-policy --repository-name "$AWS_ECR_REPO" \
  --lifecycle-policy-text "$(cat "$NUBE_DIR/politicas/ecr-limpieza.json")"

paso "Rol de ejecución de la Lambda (solo escribir sus registros en CloudWatch)"
asegurar "rol $AWS_LAMBDA_ROL" "aw iam get-role --role-name $AWS_LAMBDA_ROL" -- \
  aw iam create-role --role-name "$AWS_LAMBDA_ROL" \
  --assume-role-policy-document "$(cat "$NUBE_DIR/politicas/aws-confianza-lambda.json")" \
  --tags Key=proyecto,Value=talentcloud
cambiar aw iam attach-role-policy --role-name "$AWS_LAMBDA_ROL" \
  --policy-arn arn:aws:iam::aws:policy/service-role/AWSLambdaBasicExecutionRole

paso "Rol que asume GitHub Actions"
CONFIANZA=$(sed -e "s/__CUENTA__/$CUENTA/g" -e "s#__REPOSITORIO_INMUTABLE__#$REPOSITORIO_GITHUB_INMUTABLE#g" \
  "$NUBE_DIR/politicas/aws-confianza-github.json")
PERMISOS=$(sed -e "s/__CUENTA__/$CUENTA/g" -e "s/__REGION__/$AWS_REGION/g" -e "s/__ECR__/$AWS_ECR_REPO/g" \
  -e "s/__LAMBDA__/$AWS_LAMBDA/g" -e "s/__ROL_LAMBDA__/$AWS_LAMBDA_ROL/g" \
  "$NUBE_DIR/politicas/aws-permisos-github.json")
if existe aw iam get-role --role-name "$AWS_ROL_GITHUB"; then
  info "ya existe: rol $AWS_ROL_GITHUB (se actualiza su confianza)"
  cambiar aw iam update-assume-role-policy --role-name "$AWS_ROL_GITHUB" --policy-document "$CONFIANZA"
else
  cambiar aw iam create-role --role-name "$AWS_ROL_GITHUB" --assume-role-policy-document "$CONFIANZA" \
    --max-session-duration 3600 --tags Key=proyecto,Value=talentcloud
fi
cambiar aw iam put-role-policy --role-name "$AWS_ROL_GITHUB" --policy-name despliegue-documentos \
  --policy-document "$PERMISOS"

paso "Listo. Variable para GitHub (no es secreta, pero no la publiques en el informe):"
info "AWS_ROL_GITHUB=arn:aws:iam::<cuenta>:role/$AWS_ROL_GITHUB"
