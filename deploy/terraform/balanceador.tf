# Balanceador HTTPS global: IP fija, certificados gestionados, Cloud Armor y redirección de http a https.
# Se crea cuando hay dominios (var.dominios) y la web existe.

locals {
  hay_balanceador = length(var.dominios) > 0 && local.hay_app
}

resource "google_compute_global_address" "balanceador" {
  count = length(var.dominios) > 0 ? 1 : 0
  name  = "talentcloud-balanceador"
}

resource "google_compute_region_network_endpoint_group" "web" {
  count                 = local.hay_balanceador ? 1 : 0
  name                  = "talentcloud-web"
  region                = var.region
  network_endpoint_type = "SERVERLESS"

  cloud_run {
    service = google_cloud_run_v2_service.web[0].name
  }
}

# Límites por IP en lo que se puede abusar. Holgados a propósito: en una sala (la sustentación) muchas personas salen
# por la misma IP y Livewire consulta cada 15 s por pestaña. Complementan los límites de la propia aplicación.
resource "google_compute_security_policy" "web" {
  count = local.hay_balanceador ? 1 : 0
  name  = "talentcloud-web"
  type  = "CLOUD_ARMOR"

  rule {
    action      = "throttle"
    priority    = 1000
    description = "Páginas de inicio de sesión y recuperación de contraseña (el envío va por Livewire y lo limita la app)"
    match {
      expr {
        expression = "request.path.startsWith('/login') || request.path.startsWith('/forgot-password') || request.path.startsWith('/reset-password')"
      }
    }
    rate_limit_options {
      conform_action = "allow"
      exceed_action  = "deny(429)"
      enforce_on_key = "IP"
      rate_limit_threshold {
        count        = 300
        interval_sec = 60
      }
    }
  }

  rule {
    action      = "throttle"
    priority    = 1100
    description = "Acciones de Livewire"
    match {
      expr {
        expression = "request.path.startsWith('/livewire/')"
      }
    }
    rate_limit_options {
      conform_action = "allow"
      exceed_action  = "deny(429)"
      enforce_on_key = "IP"
      rate_limit_threshold {
        count        = 1200
        interval_sec = 60
      }
    }
  }

  rule {
    action      = "throttle"
    priority    = 1200
    description = "Registros de empresa y postulante"
    match {
      expr {
        expression = "request.path.startsWith('/registro') || request.path.startsWith('/register')"
      }
    }
    rate_limit_options {
      conform_action = "allow"
      exceed_action  = "deny(429)"
      enforce_on_key = "IP"
      rate_limit_threshold {
        count        = 60
        interval_sec = 60
      }
    }
  }

  rule {
    action      = "allow"
    priority    = 2147483647
    description = "Todo lo demás"
    match {
      versioned_expr = "SRC_IPS_V1"
      config {
        src_ip_ranges = ["*"]
      }
    }
  }
}

resource "google_compute_backend_service" "web" {
  count                 = local.hay_balanceador ? 1 : 0
  name                  = "talentcloud-web"
  load_balancing_scheme = "EXTERNAL_MANAGED"
  protocol              = "HTTPS"
  security_policy       = google_compute_security_policy.web[0].id

  backend {
    group = google_compute_region_network_endpoint_group.web[0].id
  }

  log_config {
    enable      = true
    sample_rate = 1.0
  }
}

resource "google_compute_url_map" "web" {
  count           = local.hay_balanceador ? 1 : 0
  name            = "talentcloud-web"
  default_service = google_compute_backend_service.web[0].id
}

# Un certificado por dominio: el de prueba se activa sin esperar al dominio definitivo.
resource "google_compute_managed_ssl_certificate" "dominios" {
  for_each = local.hay_balanceador ? toset(var.dominios) : toset([])
  name     = "talentcloud-${replace(each.value, ".", "-")}"

  managed {
    domains = [each.value]
  }
}

resource "google_compute_target_https_proxy" "web" {
  count            = local.hay_balanceador ? 1 : 0
  name             = "talentcloud-web"
  url_map          = google_compute_url_map.web[0].id
  ssl_certificates = [for certificado in google_compute_managed_ssl_certificate.dominios : certificado.id]
}

resource "google_compute_global_forwarding_rule" "https" {
  count                 = local.hay_balanceador ? 1 : 0
  name                  = "talentcloud-https"
  load_balancing_scheme = "EXTERNAL_MANAGED"
  ip_address            = google_compute_global_address.balanceador[0].id
  port_range            = "443"
  target                = google_compute_target_https_proxy.web[0].id
}

resource "google_compute_url_map" "redireccion" {
  count = local.hay_balanceador ? 1 : 0
  name  = "talentcloud-a-https"

  default_url_redirect {
    https_redirect         = true
    strip_query            = false
    redirect_response_code = "MOVED_PERMANENTLY_DEFAULT"
  }
}

resource "google_compute_target_http_proxy" "redireccion" {
  count   = local.hay_balanceador ? 1 : 0
  name    = "talentcloud-a-https"
  url_map = google_compute_url_map.redireccion[0].id
}

resource "google_compute_global_forwarding_rule" "http" {
  count                 = local.hay_balanceador ? 1 : 0
  name                  = "talentcloud-http"
  load_balancing_scheme = "EXTERNAL_MANAGED"
  ip_address            = google_compute_global_address.balanceador[0].id
  port_range            = "80"
  target                = google_compute_target_http_proxy.redireccion[0].id
}
