variable "proyecto" {
  description = "Proyecto de Google Cloud del producto."
  type        = string
  default     = "talentcloud-prod-2026"
}

variable "region" {
  description = "Región de todo el producto (Santiago: la más cercana a Lima)."
  type        = string
  default     = "southamerica-west1"
}

variable "zona" {
  description = "Zona de la base y de los workers (una sola zona: riesgo aceptado en el plan, sección 5.3)."
  type        = string
  default     = "southamerica-west1-a"
}

variable "entorno" {
  description = "produccion o staging: sufijo de nombres y etiqueta de costo."
  type        = string
  default     = "produccion"
}

variable "imagenes" {
  description = <<-EOT
    Imágenes publicadas en Artifact Registry. Vacías = todavía no se despliegan los servicios (primer apply: solo
    cimientos). Claves: app (PHP-FPM, también los workers y el Job de migraciones), web (Caddy), analisis, matching,
    documentos.
  EOT
  type = object({
    app        = optional(string, "")
    web        = optional(string, "")
    analisis   = optional(string, "")
    matching   = optional(string, "")
    documentos = optional(string, "")
  })
  default = {}
}

variable "dominios" {
  description = "Dominios del balanceador, cada uno con su certificado gestionado. Vacío = sin balanceador todavía."
  type        = list(string)
  default     = []
}

variable "app_url" {
  description = "APP_URL de Laravel (el dominio de prueba antes del corte, el definitivo después)."
  type        = string
  default     = "https://talentcloudia.online"
}

variable "documentos_lambda_url" {
  description = "URL de la función Lambda de documentos (principal). Vacía = Cloud Run es el principal (hasta el paso 10)."
  type        = string
  default     = ""
}

variable "correo_alertas" {
  description = "Correo que recibe las alertas de monitoreo. Vacío = sin alertas todavía."
  type        = string
  default     = ""
}

variable "web_max_instancias" {
  description = "Tope de instancias de la web (presupuesto de conexiones: máximo × 10 procesos + workers + 10 ≤ max_connections)."
  type        = number
  default     = 3
}
