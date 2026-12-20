# Imágenes del producto en la misma región que las instancias (arrancan antes y sin tráfico entre regiones).
resource "google_artifact_registry_repository" "talentcloud" {
  repository_id = "talentcloud"
  location      = var.region
  format        = "DOCKER"
  description   = "Imágenes de TalentCloud AI"

  cleanup_policy_dry_run = false

  # Se conservan las 10 versiones más recientes de cada imagen; las demás se borran solas.
  cleanup_policies {
    id     = "conservar-recientes"
    action = "KEEP"
    most_recent_versions {
      keep_count = 10
    }
  }
  cleanup_policies {
    id     = "borrar-antiguas"
    action = "DELETE"
    condition {
      older_than = "2592000s"
    }
  }

  labels = {
    servicio   = "imagenes"
    componente = "plataforma"
  }

  depends_on = [google_project_service.apis]
}
