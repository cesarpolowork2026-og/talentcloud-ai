# Una cuenta de servicio por pieza, con solo los permisos que usa (plan, sección 7.1). Sin claves JSON.
locals {
  cuentas = {
    web         = "TalentCloud · web (Cloud Run)"
    workers     = "TalentCloud · workers y programador (Compute Engine)"
    migraciones = "TalentCloud · migraciones (Cloud Run Job)"
    analisis    = "TalentCloud · servicio de análisis"
    matching    = "TalentCloud · servicio de matching"
    documentos  = "TalentCloud · servicio de documentos"
  }

  # Qué secretos lee cada cuenta.
  secretos_por_cuenta = {
    web     = ["app-key", "db-app", "mail-password", "clave-analisis", "clave-matching", "clave-documentos-gcp", "clave-documentos-aws"]
    workers = ["app-key", "db-app", "mail-password", "clave-analisis", "clave-matching", "clave-documentos-gcp", "clave-documentos-aws"]
    # La resiembra de la demo corre aquí y usa los servicios como en uso real (IA, documentos, correo).
    migraciones = ["app-key", "db-migraciones", "db-app", "mail-password", "clave-analisis", "clave-matching", "clave-documentos-gcp", "clave-documentos-aws"]
    analisis    = ["clave-analisis"]
    matching    = ["clave-matching", "clave-analisis"]
    documentos  = ["clave-documentos-gcp"]
  }

  lecturas_de_secretos = merge([
    for cuenta, secretos in local.secretos_por_cuenta : {
      for secreto in secretos : "${cuenta}/${secreto}" => { cuenta = cuenta, secreto = secreto }
    }
  ]...)
}

resource "google_service_account" "cuentas" {
  for_each     = local.cuentas
  account_id   = "sa-${each.key}"
  display_name = each.value
  depends_on   = [google_project_service.apis]
}

resource "google_secret_manager_secret_iam_member" "lectura" {
  for_each  = local.lecturas_de_secretos
  secret_id = google_secret_manager_secret.secretos[each.value.secreto].id
  role      = "roles/secretmanager.secretAccessor"
  member    = "serviceAccount:${google_service_account.cuentas[each.value.cuenta].email}"
}

# Conectarse a Cloud SQL (la web, los workers y el Job de migraciones).
resource "google_project_iam_member" "cloudsql_cliente" {
  for_each = toset(["web", "workers", "migraciones"])
  project  = var.proyecto
  role     = "roles/cloudsql.client"
  member   = "serviceAccount:${google_service_account.cuentas[each.value].email}"
}

# Leer y escribir objetos SOLO en el bucket de archivos (no en otros buckets del proyecto).
resource "google_storage_bucket_iam_member" "archivos" {
  for_each = toset(["web", "workers", "migraciones"])
  bucket   = google_storage_bucket.archivos.name
  role     = "roles/storage.objectUser"
  member   = "serviceAccount:${google_service_account.cuentas[each.value].email}"
}

# Las VMs de workers: descargar la imagen y enviar sus registros y métricas (Cloud Run lo hace por su cuenta).
resource "google_artifact_registry_repository_iam_member" "workers" {
  location   = google_artifact_registry_repository.talentcloud.location
  repository = google_artifact_registry_repository.talentcloud.name
  role       = "roles/artifactregistry.reader"
  member     = "serviceAccount:${google_service_account.cuentas["workers"].email}"
}

resource "google_project_iam_member" "workers_observabilidad" {
  for_each = toset(["roles/logging.logWriter", "roles/monitoring.metricWriter"])
  project  = var.proyecto
  role     = each.value
  member   = "serviceAccount:${google_service_account.cuentas["workers"].email}"
}
