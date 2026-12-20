# Cloud SQL PostgreSQL 17 (pgvector y unaccent los crean las migraciones). Solo IP privada y conexiones cifradas.
# Los usuarios (talentcloud_migraciones, dueño del esquema, y talentcloud_app, solo datos) y sus contraseñas NO están
# aquí: se crean con gcloud y SQL leyendo Secret Manager, para que ninguna contraseña quede en el estado de Terraform.

resource "google_sql_database_instance" "principal" {
  name                = "talentcloud-pg"
  database_version    = "POSTGRES_17"
  region              = var.region
  deletion_protection = true

  settings {
    edition           = "ENTERPRISE"
    tier              = "db-custom-1-3840"
    availability_type = "ZONAL" # Riesgo aceptado (plan 5.3): REGIONAL duplica el costo.
    disk_type         = "PD_SSD"
    disk_size         = 10
    disk_autoresize   = true

    disk_autoresize_limit = 50

    location_preference {
      zone = var.zona
    }

    ip_configuration {
      ipv4_enabled                                  = false
      private_network                               = google_compute_network.talentcloud.id
      enable_private_path_for_google_cloud_services = true
      ssl_mode                                      = "ENCRYPTED_ONLY"
    }

    # RPO ≤ 5 min: respaldo diario + registros de transacciones (PITR) de 7 días.
    backup_configuration {
      enabled                        = true
      start_time                     = "08:00" # 03:00 en Lima
      point_in_time_recovery_enabled = true
      transaction_log_retention_days = 7

      backup_retention_settings {
        retained_backups = 7
      }
    }

    maintenance_window {
      day          = 7 # domingo
      hour         = 9 # 04:00 en Lima
      update_track = "stable"
    }

    insights_config {
      query_insights_enabled  = true
      record_application_tags = false
      record_client_address   = false
    }

    database_flags {
      name  = "log_min_duration_statement"
      value = "1000"
    }

    user_labels = {
      servicio   = "base-de-datos"
      componente = "datos"
    }
  }

  depends_on = [google_service_networking_connection.servicios_gestionados]
}

resource "google_sql_database" "talentcloud" {
  name     = "talentcloud"
  instance = google_sql_database_instance.principal.name
}
