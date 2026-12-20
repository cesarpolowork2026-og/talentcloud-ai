# Contenedores de los secretos. Los VALORES se cargan con gcloud (nunca pasan por Terraform ni por su estado).
locals {
  secretos = {
    "app-key"              = "APP_KEY de Laravel"
    "db-app"               = "Contraseña de talentcloud_app (solo datos)"
    "db-migraciones"       = "Contraseña de talentcloud_migraciones (dueño del esquema)"
    "mail-password"        = "Clave SMTP de Resend"
    "clave-analisis"       = "X-Api-Key del servicio de análisis"
    "clave-matching"       = "X-Api-Key del servicio de matching"
    "clave-documentos-gcp" = "X-Api-Key del servicio de documentos en Cloud Run"
    "clave-documentos-aws" = "X-Api-Key del servicio de documentos en AWS Lambda"
  }
}

resource "google_secret_manager_secret" "secretos" {
  for_each  = local.secretos
  secret_id = each.key

  replication {
    user_managed {
      replicas {
        location = var.region
      }
    }
  }

  labels = {
    servicio   = "secretos"
    componente = "plataforma"
  }

  annotations = {
    descripcion = each.value
  }

  depends_on = [google_project_service.apis]
}
