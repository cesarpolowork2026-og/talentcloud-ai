# Infraestructura de TalentCloud AI en Google Cloud (proyecto del producto). Ver deploy/PLAN_MIGRACION_NUBE.md.
#
# El estado vive en un bucket versionado del mismo proyecto (se crea una vez con gcloud, antes del primer init):
#   terraform init -backend-config="bucket=talentcloud-prod-2026-tfstate"
terraform {
  required_version = ">= 1.9"

  required_providers {
    google = {
      source  = "hashicorp/google"
      version = ">= 6.20, < 8.0"
    }
  }

  backend "gcs" {
    prefix = "produccion"
  }
}

provider "google" {
  project = var.proyecto
  region  = var.region

  # Toda la infraestructura lleva las etiquetas de costo de la sección 11.4 del plan.
  default_labels = {
    producto     = "talentcloud"
    entorno      = var.entorno
    centro_costo = "producto"
  }
}
