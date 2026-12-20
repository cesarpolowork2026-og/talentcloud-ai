# Cloud Run: web (Caddy + PHP-FPM como contenedor auxiliar), análisis, matching y documentos, y el Job de migraciones.
# Solo se crean cuando sus imágenes están publicadas (var.imagenes).

locals {
  hay_microservicios = var.imagenes.analisis != "" && var.imagenes.matching != "" && var.imagenes.documentos != ""
  hay_app            = local.hay_microservicios && var.imagenes.app != "" && var.imagenes.web != ""

  red_privada = {
    network    = google_compute_network.talentcloud.id
    subnetwork = google_compute_subnetwork.principal.id
  }

  url_analisis   = local.hay_microservicios ? google_cloud_run_v2_service.analisis[0].uri : ""
  url_matching   = local.hay_microservicios ? google_cloud_run_v2_service.matching[0].uri : ""
  url_documentos = local.hay_microservicios ? google_cloud_run_v2_service.documentos[0].uri : ""

  # Variables de Laravel sin secretos (deploy/nube/app.env.example). Las mismas para la web, los workers y el Job.
  entorno_laravel = {
    APP_NAME                  = "TalentCloud AI"
    APP_ENV                   = "production"
    APP_DEBUG                 = "false"
    APP_URL                   = var.app_url
    APP_TIMEZONE              = "America/Lima"
    APP_LOCALE                = "es"
    APP_FALLBACK_LOCALE       = "es"
    LOG_CHANNEL               = "stderr"
    LOG_STDERR_FORMATTER      = "App\\Support\\Nube\\FormatoCloudLogging"
    LOG_LEVEL                 = "info"
    GOOGLE_CLOUD_PROJECT      = var.proyecto
    SESSION_DRIVER            = "database"
    SESSION_SECURE_COOKIE     = "true"
    CACHE_STORE               = "database"
    QUEUE_CONNECTION          = "database"
    PERMISSION_CACHE_STORE    = "default"
    DB_CONNECTION             = "pgsql"
    DB_HOST                   = google_sql_database_instance.principal.private_ip_address
    DB_PORT                   = "5432"
    DB_DATABASE               = google_sql_database.talentcloud.name
    DB_USERNAME               = "talentcloud_app"
    DB_SSLMODE                = "require"
    ARCHIVOS_DRIVER           = "gcs"
    ARCHIVOS_BUCKET           = google_storage_bucket.archivos.name
    LIVEWIRE_DISCO_TEMPORAL   = "subidas"
    NUBE_AUTENTICACION_IAM    = "true"
    IA_HABILITADA             = "true"
    MATCHING_ENGINE           = "http"
    IA_URL                    = local.url_analisis
    IA_MATCHING_URL           = local.url_matching
    IA_TIMEOUT                = "30"
    IA_REINTENTOS             = "2"
    DOCUMENTOS_HABILITADO     = "true"
    DOCUMENTOS_URL            = var.documentos_lambda_url != "" ? var.documentos_lambda_url : local.url_documentos
    DOCUMENTOS_URL_RESPALDO   = var.documentos_lambda_url != "" ? local.url_documentos : ""
    DOCUMENTOS_TIMEOUT        = "30"
    MAIL_MAILER               = "smtp"
    MAIL_HOST                 = "smtp.resend.com"
    MAIL_PORT                 = "587"
    MAIL_USERNAME             = "resend"
    MAIL_FROM_ADDRESS         = "no-responder@talentcloudia.online"
    MAIL_FROM_NAME            = "TalentCloud AI"
    MAIL_REPLY_TO_ADDRESS     = "talentcloudia@gmail.com"
    CORREO_DOMINIOS_SIN_ENVIO = "correo.com,nimbus.com,vela.studio,rutasur.pe,nunasalud.pe,brioretail.pe,orbita.dev,alturacafe.pe,talentcloud.ai,example.com,example.org,example.net,andeslogistica.pe,mailprueba.pe"
    CORREO_LOGO_URL           = "${var.app_url}/marca/talentcloud-ai-correo.png"
    SOPORTE_CORREO            = "talentcloudia@gmail.com"
    AVISOS_DEMORA_MINUTOS     = "2"
    TRUSTED_PROXIES           = length(var.dominios) > 0 ? "REMOTE_ADDR,${google_compute_global_address.balanceador[0].address}" : "REMOTE_ADDR"
  }

  # Variable de entorno => secreto de Secret Manager.
  secretos_laravel = {
    APP_KEY                     = "app-key"
    DB_PASSWORD                 = "db-app"
    MAIL_PASSWORD               = "mail-password"
    IA_API_KEY                  = "clave-analisis"
    IA_MATCHING_API_KEY         = "clave-matching"
    DOCUMENTOS_API_KEY          = var.documentos_lambda_url != "" ? "clave-documentos-aws" : "clave-documentos-gcp"
    DOCUMENTOS_RESPALDO_API_KEY = "clave-documentos-gcp"
  }
}

# — Análisis: carga el modelo (≈15 s), una instancia siempre lista —
resource "google_cloud_run_v2_service" "analisis" {
  count               = local.hay_microservicios ? 1 : 0
  name                = "analisis"
  location            = var.region
  ingress             = "INGRESS_TRAFFIC_INTERNAL_ONLY"
  deletion_protection = false
  labels              = { servicio = "analisis", componente = "ia" }

  template {
    service_account                  = google_service_account.cuentas["analisis"].email
    max_instance_request_concurrency = 8
    timeout                          = "60s"

    scaling {
      min_instance_count = 1
      max_instance_count = 2
    }

    containers {
      image = var.imagenes.analisis

      resources {
        limits            = { cpu = "1", memory = "2Gi" }
        cpu_idle          = true
        startup_cpu_boost = true
      }

      env {
        name = "TALENTCLOUD_AI_API_KEY"
        value_source {
          secret_key_ref {
            secret  = google_secret_manager_secret.secretos["clave-analisis"].secret_id
            version = "latest"
          }
        }
      }

      startup_probe {
        http_get {
          path = "/health"
        }
        period_seconds    = 5
        timeout_seconds   = 3
        failure_threshold = 24
      }
    }
  }

  depends_on = [google_secret_manager_secret_iam_member.lectura]
}

# — Matching: llama al análisis por la VPC con token de identidad —
resource "google_cloud_run_v2_service" "matching" {
  count               = local.hay_microservicios ? 1 : 0
  name                = "matching"
  location            = var.region
  ingress             = "INGRESS_TRAFFIC_INTERNAL_ONLY"
  deletion_protection = false
  labels              = { servicio = "matching", componente = "ia" }

  template {
    service_account                  = google_service_account.cuentas["matching"].email
    max_instance_request_concurrency = 8
    timeout                          = "60s"

    scaling {
      min_instance_count = 0
      max_instance_count = 2
    }

    vpc_access {
      network_interfaces {
        network    = local.red_privada.network
        subnetwork = local.red_privada.subnetwork
      }
      egress = "ALL_TRAFFIC"
    }

    containers {
      image = var.imagenes.matching

      resources {
        limits            = { cpu = "1", memory = "512Mi" }
        cpu_idle          = true
        startup_cpu_boost = true
      }

      env {
        name  = "MATCHING_ANALISIS_URL"
        value = google_cloud_run_v2_service.analisis[0].uri
      }
      env {
        name  = "MATCHING_AUTENTICACION_IAM"
        value = "true"
      }
      env {
        name = "MATCHING_API_KEY"
        value_source {
          secret_key_ref {
            secret  = google_secret_manager_secret.secretos["clave-matching"].secret_id
            version = "latest"
          }
        }
      }
      env {
        name = "MATCHING_ANALISIS_API_KEY"
        value_source {
          secret_key_ref {
            secret  = google_secret_manager_secret.secretos["clave-analisis"].secret_id
            version = "latest"
          }
        }
      }

      startup_probe {
        http_get {
          path = "/health"
        }
        period_seconds    = 5
        failure_threshold = 12
      }
    }
  }

  depends_on = [google_secret_manager_secret_iam_member.lectura]
}

# — Documentos en Cloud Run: respaldo del de AWS Lambda (o principal hasta que exista) —
resource "google_cloud_run_v2_service" "documentos" {
  count               = local.hay_microservicios ? 1 : 0
  name                = "documentos"
  location            = var.region
  ingress             = "INGRESS_TRAFFIC_INTERNAL_ONLY"
  deletion_protection = false
  labels              = { servicio = "documentos", componente = "documentos" }

  template {
    service_account                  = google_service_account.cuentas["documentos"].email
    max_instance_request_concurrency = 4
    timeout                          = "60s"

    scaling {
      min_instance_count = 0
      max_instance_count = 2
    }

    containers {
      image = var.imagenes.documentos

      resources {
        limits            = { cpu = "1", memory = "512Mi" }
        cpu_idle          = true
        startup_cpu_boost = true
      }

      env {
        name = "DOCUMENTOS_API_KEY"
        value_source {
          secret_key_ref {
            secret  = google_secret_manager_secret.secretos["clave-documentos-gcp"].secret_id
            version = "latest"
          }
        }
      }

      startup_probe {
        http_get {
          path = "/health"
        }
        period_seconds    = 5
        failure_threshold = 12
      }
    }
  }

  depends_on = [google_secret_manager_secret_iam_member.lectura]
}

# Quién puede llamar a cada microservicio (IAM run.invoker; además piden su X-Api-Key).
locals {
  invocadores = local.hay_microservicios ? {
    "analisis/web"           = { servicio = "analisis", cuenta = "web" }
    "analisis/workers"       = { servicio = "analisis", cuenta = "workers" }
    "analisis/matching"      = { servicio = "analisis", cuenta = "matching" }
    "matching/web"           = { servicio = "matching", cuenta = "web" }
    "matching/workers"       = { servicio = "matching", cuenta = "workers" }
    "documentos/web"         = { servicio = "documentos", cuenta = "web" }
    "documentos/workers"     = { servicio = "documentos", cuenta = "workers" }
    "analisis/migraciones"   = { servicio = "analisis", cuenta = "migraciones" }
    "matching/migraciones"   = { servicio = "matching", cuenta = "migraciones" }
    "documentos/migraciones" = { servicio = "documentos", cuenta = "migraciones" }
  } : {}

  microservicios = local.hay_microservicios ? {
    analisis   = google_cloud_run_v2_service.analisis[0].name
    matching   = google_cloud_run_v2_service.matching[0].name
    documentos = google_cloud_run_v2_service.documentos[0].name
  } : {}
}

resource "google_cloud_run_v2_service_iam_member" "invocadores" {
  for_each = local.invocadores
  name     = local.microservicios[each.value.servicio]
  location = var.region
  role     = "roles/run.invoker"
  member   = "serviceAccount:${google_service_account.cuentas[each.value.cuenta].email}"
}

# — Web: Caddy recibe (puerto 8080) y habla con PHP-FPM en 127.0.0.1:9000, dentro de la misma instancia —
resource "google_cloud_run_v2_service" "web" {
  count               = local.hay_app ? 1 : 0
  name                = "web"
  location            = var.region
  ingress             = "INGRESS_TRAFFIC_INTERNAL_LOAD_BALANCER" # Solo por el balanceador (Cloud Armor, certificado).
  deletion_protection = false
  labels              = { servicio = "web", componente = "aplicacion" }

  template {
    service_account                  = google_service_account.cuentas["web"].email
    max_instance_request_concurrency = 20
    timeout                          = "120s"

    scaling {
      min_instance_count = 1
      max_instance_count = var.web_max_instancias
    }

    vpc_access {
      network_interfaces {
        network    = local.red_privada.network
        subnetwork = local.red_privada.subnetwork
      }
      egress = "ALL_TRAFFIC"
    }

    containers {
      name       = "caddy"
      image      = var.imagenes.web
      depends_on = ["app"]

      ports {
        container_port = 8080
      }

      resources {
        limits   = { cpu = "1", memory = "256Mi" }
        cpu_idle = true
      }

      env {
        name  = "SITE_ADDRESS"
        value = ":8080"
      }
      env {
        name  = "PHP_FPM_ADDRESS"
        value = "127.0.0.1:9000"
      }
      env {
        name  = "CADDY_PROXIES_CONFIABLES"
        value = "0.0.0.0/0 ::/0"
      }
    }

    containers {
      name  = "app"
      image = var.imagenes.app

      resources {
        limits            = { cpu = "1", memory = "1Gi" }
        cpu_idle          = true
        startup_cpu_boost = true
      }

      env {
        name  = "PHP_FPM_MAX_CHILDREN"
        value = "10"
      }

      dynamic "env" {
        for_each = local.entorno_laravel
        content {
          name  = env.key
          value = env.value
        }
      }

      dynamic "env" {
        for_each = local.secretos_laravel
        content {
          name = env.key
          value_source {
            secret_key_ref {
              secret  = google_secret_manager_secret.secretos[env.value].secret_id
              version = "latest"
            }
          }
        }
      }

      # Caddy espera a que PHP-FPM acepte conexiones (el arranque guarda en caché la configuración: ≈2 s).
      startup_probe {
        tcp_socket {
          port = 9000
        }
        period_seconds    = 2
        timeout_seconds   = 2
        failure_threshold = 30
      }
    }
  }

  depends_on = [google_secret_manager_secret_iam_member.lectura, google_cloud_run_v2_service_iam_member.invocadores]
}

# La web es pública, pero solo por el balanceador (su ingreso no acepta tráfico directo de internet).
resource "google_cloud_run_v2_service_iam_member" "web_publica" {
  count    = local.hay_app ? 1 : 0
  name     = google_cloud_run_v2_service.web[0].name
  location = var.region
  role     = "roles/run.invoker"
  member   = "allUsers"
}

# — Migraciones (y tareas puntuales: resiembra, creación de usuarios): con el usuario dueño del esquema —
resource "google_cloud_run_v2_job" "migraciones" {
  count               = local.hay_app ? 1 : 0
  name                = "migraciones"
  location            = var.region
  deletion_protection = false
  labels              = { servicio = "migraciones", componente = "aplicacion" }

  template {
    task_count = 1

    template {
      service_account = google_service_account.cuentas["migraciones"].email
      timeout         = "1800s"
      max_retries     = 0

      vpc_access {
        network_interfaces {
          network    = local.red_privada.network
          subnetwork = local.red_privada.subnetwork
        }
        egress = "ALL_TRAFFIC"
      }

      containers {
        image = var.imagenes.app
        args  = ["php", "artisan", "migrate", "--force"]

        resources {
          limits = { cpu = "1", memory = "1Gi" }
        }

        dynamic "env" {
          for_each = merge(local.entorno_laravel, { DB_USERNAME = "talentcloud_migraciones", LOG_LEVEL = "debug" })
          content {
            name  = env.key
            value = env.value
          }
        }

        dynamic "env" {
          for_each = merge(local.secretos_laravel, { DB_PASSWORD = "db-migraciones", DB_PASSWORD_APP = "db-app" })
          content {
            name = env.key
            value_source {
              secret_key_ref {
                secret  = google_secret_manager_secret.secretos[env.value].secret_id
                version = "latest"
              }
            }
          }
        }
      }
    }
  }

  depends_on = [google_secret_manager_secret_iam_member.lectura]
}
