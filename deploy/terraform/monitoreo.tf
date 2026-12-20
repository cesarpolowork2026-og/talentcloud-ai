# Observabilidad (plan, sección 8): métricas basadas en registros, chequeo de disponibilidad y alertas por correo.

locals {
  hay_alertas = var.correo_alertas != "" && local.hay_balanceador
}

# Profundidad de la cola de IA: la escribe el programador cada minuto («Profundidad de las colas»).
resource "google_logging_metric" "cola_ia" {
  name   = "talentcloud/cola_ia"
  filter = "jsonPayload.message=\"Profundidad de las colas\""

  metric_descriptor {
    metric_kind = "DELTA"
    value_type  = "DISTRIBUTION"
    unit        = "1"
  }

  value_extractor = "EXTRACT(jsonPayload.contexto.ia)"

  bucket_options {
    exponential_buckets {
      num_finite_buckets = 10
      growth_factor      = 2
      scale              = 1
    }
  }
}

# Matching resuelto con el análisis básico porque la IA no respondió.
resource "google_logging_metric" "matching_basico" {
  name   = "talentcloud/matching_basico"
  filter = "jsonPayload.message=\"Matching con el motor de respaldo\""

  metric_descriptor {
    metric_kind = "DELTA"
    value_type  = "INT64"
    unit        = "1"
  }
}

resource "google_monitoring_notification_channel" "correo" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "TalentCloud · alertas"
  type         = "email"

  labels = {
    email_address = var.correo_alertas
  }
}

resource "google_monitoring_uptime_check_config" "login" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "TalentCloud · inicio de sesión"
  timeout      = "10s"
  period       = "60s"

  http_check {
    path         = "/login"
    port         = 443
    use_ssl      = true
    validate_ssl = true
  }

  monitored_resource {
    type = "uptime_url"
    labels = {
      project_id = var.proyecto
      host       = var.dominios[0]
    }
  }

  content_matchers {
    content = "TalentCloud"
  }
}

resource "google_monitoring_alert_policy" "caida" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "La web no responde"
  combiner     = "OR"

  conditions {
    display_name = "Chequeo de /login fallido"
    condition_threshold {
      filter          = "metric.type=\"monitoring.googleapis.com/uptime_check/check_passed\" AND resource.type=\"uptime_url\" AND metric.label.check_id=\"${google_monitoring_uptime_check_config.login[0].uptime_check_id}\""
      comparison      = "COMPARISON_GT"
      threshold_value = 1
      duration        = "120s"
      aggregations {
        alignment_period     = "60s"
        per_series_aligner   = "ALIGN_NEXT_OLDER"
        cross_series_reducer = "REDUCE_COUNT_FALSE"
        group_by_fields      = ["resource.label.host"]
      }
    }
  }

  notification_channels = [google_monitoring_notification_channel.correo[0].id]
}

resource "google_monitoring_alert_policy" "errores_5xx" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "Errores 5xx en la web"
  combiner     = "OR"

  conditions {
    display_name = "Más de 10 respuestas 5xx en 5 minutos"
    condition_threshold {
      filter          = "metric.type=\"run.googleapis.com/request_count\" AND resource.type=\"cloud_run_revision\" AND resource.label.service_name=\"web\" AND metric.label.response_code_class=\"5xx\""
      comparison      = "COMPARISON_GT"
      threshold_value = 10
      duration        = "0s"
      aggregations {
        alignment_period     = "300s"
        per_series_aligner   = "ALIGN_SUM"
        cross_series_reducer = "REDUCE_SUM"
      }
    }
  }

  notification_channels = [google_monitoring_notification_channel.correo[0].id]
}

resource "google_monitoring_alert_policy" "conexiones_bd" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "Conexiones a la base cerca del máximo"
  combiner     = "OR"

  conditions {
    display_name = "Más de 80 conexiones (máximo 100)"
    condition_threshold {
      filter          = "metric.type=\"cloudsql.googleapis.com/database/postgresql/num_backends\" AND resource.type=\"cloudsql_database\""
      comparison      = "COMPARISON_GT"
      threshold_value = 80
      duration        = "300s"
      aggregations {
        alignment_period     = "60s"
        per_series_aligner   = "ALIGN_MEAN"
        cross_series_reducer = "REDUCE_SUM"
      }
    }
  }

  notification_channels = [google_monitoring_notification_channel.correo[0].id]
}

resource "google_monitoring_alert_policy" "cola_ia" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "Cola de IA acumulada"
  combiner     = "OR"

  conditions {
    display_name = "Más de 200 trabajos durante 10 minutos"
    condition_threshold {
      filter          = "metric.type=\"logging.googleapis.com/user/${google_logging_metric.cola_ia.name}\""
      comparison      = "COMPARISON_GT"
      threshold_value = 200
      duration        = "600s"
      aggregations {
        alignment_period     = "60s"
        per_series_aligner   = "ALIGN_PERCENTILE_50"
        cross_series_reducer = "REDUCE_MAX"
      }
    }
  }

  notification_channels = [google_monitoring_notification_channel.correo[0].id]
}

resource "google_monitoring_alert_policy" "matching_basico" {
  count        = local.hay_alertas ? 1 : 0
  display_name = "La IA no responde (matching con el análisis básico)"
  combiner     = "OR"

  conditions {
    display_name = "Más de 10 en 15 minutos"
    condition_threshold {
      filter          = "metric.type=\"logging.googleapis.com/user/${google_logging_metric.matching_basico.name}\""
      comparison      = "COMPARISON_GT"
      threshold_value = 10
      duration        = "0s"
      aggregations {
        alignment_period     = "900s"
        per_series_aligner   = "ALIGN_SUM"
        cross_series_reducer = "REDUCE_SUM"
      }
    }
  }

  notification_channels = [google_monitoring_notification_channel.correo[0].id]
}
