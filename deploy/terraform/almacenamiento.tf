# Bucket privado de archivos: CV y fotos (prefijo cvs/) y subidas temporales de Livewire (prefijo subidas/).
resource "google_storage_bucket" "archivos" {
  name                        = "${var.proyecto}-archivos"
  location                    = var.region # Chile: lo dice la política de privacidad.
  storage_class               = "STANDARD"
  uniform_bucket_level_access = true
  public_access_prevention    = "enforced"
  force_destroy               = false

  # Un CV borrado o reemplazado por error se puede recuperar durante 7 días.
  soft_delete_policy {
    retention_duration_seconds = 604800
  }

  # Las subidas temporales que nadie guardó se borran al día (la limpieza de Livewire está apagada en GCS).
  lifecycle_rule {
    condition {
      age            = 1
      matches_prefix = ["subidas/"]
    }
    action {
      type = "Delete"
    }
  }

  labels = {
    servicio   = "archivos"
    componente = "datos"
  }

  depends_on = [google_project_service.apis]
}
