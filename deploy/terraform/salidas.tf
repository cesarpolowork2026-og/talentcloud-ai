output "ip_balanceador" {
  description = "IP global del balanceador: va en el DNS (registro A) y en TRUSTED_PROXIES."
  value       = length(var.dominios) > 0 ? google_compute_global_address.balanceador[0].address : null
}

output "bucket_archivos" {
  value = google_storage_bucket.archivos.name
}

output "base_ip_privada" {
  value = google_sql_database_instance.principal.private_ip_address
}

output "base_conexion" {
  value = google_sql_database_instance.principal.connection_name
}

output "repositorio_imagenes" {
  value = "${var.region}-docker.pkg.dev/${var.proyecto}/${google_artifact_registry_repository.talentcloud.repository_id}"
}

output "urls_servicios" {
  value = local.hay_microservicios ? {
    analisis   = local.url_analisis
    matching   = local.url_matching
    documentos = local.url_documentos
  } : null
}
