# Copiar como produccion.tfvars (no se versiona) y completar. Sin secretos: los valores van a Secret Manager.
imagenes = {
  app        = "southamerica-west1-docker.pkg.dev/talentcloud-prod-2026/talentcloud/app:<etiqueta>"
  web        = "southamerica-west1-docker.pkg.dev/talentcloud-prod-2026/talentcloud/web:<etiqueta>"
  analisis   = "southamerica-west1-docker.pkg.dev/talentcloud-prod-2026/talentcloud/analisis:<etiqueta>"
  matching   = "southamerica-west1-docker.pkg.dev/talentcloud-prod-2026/talentcloud/matching:<etiqueta>"
  documentos = "southamerica-west1-docker.pkg.dev/talentcloud-prod-2026/talentcloud/documentos:<etiqueta>"
}
dominios       = ["nube.talentcloudia.online"]
app_url        = "https://nube.talentcloudia.online"
correo_alertas = "<correo>"
