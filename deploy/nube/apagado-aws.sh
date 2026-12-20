#!/usr/bin/env bash
# Apagado de la parte de AWS (en local, con la sesión de administrador): la Lambda de documentos, su Function URL
# y las imágenes de ECR. Con BORRAR_TODO=1 también los roles y el proveedor OIDC de GitHub.
#   SECO=1 ./apagado-aws.sh   -> muestra lo que haría sin borrar nada
source "$(dirname "$0")/comun.sh"
aw() { aws --region "$AWS_REGION" "$@"; }

paso "Lambda de documentos"
if existe aw lambda get-function --function-name "$AWS_LAMBDA"; then
  cambiar aw lambda delete-function --function-name "$AWS_LAMBDA"
else
  info "no existe: Lambda $AWS_LAMBDA"
fi

paso "Repositorio ECR (con sus imágenes)"
if existe aw ecr describe-repositories --repository-names "$AWS_ECR_REPO"; then
  cambiar aw ecr delete-repository --repository-name "$AWS_ECR_REPO" --force
fi

if [ "${BORRAR_TODO:-0}" = "1" ]; then
  paso "Roles y proveedor OIDC"
  CUENTA=$(aw sts get-caller-identity --query Account --output text)
  cambiar aw iam delete-role-policy --role-name "$AWS_ROL_GITHUB" --policy-name despliegue-documentos || true
  cambiar aw iam delete-role --role-name "$AWS_ROL_GITHUB" || true
  cambiar aw iam detach-role-policy --role-name "$AWS_LAMBDA_ROL" \
    --policy-arn arn:aws:iam::aws:policy/service-role/AWSLambdaBasicExecutionRole || true
  cambiar aw iam delete-role --role-name "$AWS_LAMBDA_ROL" || true
  cambiar aw iam delete-open-id-connect-provider \
    --open-id-connect-provider-arn "arn:aws:iam::${CUENTA}:oidc-provider/token.actions.githubusercontent.com" || true
fi
paso "Listo"
