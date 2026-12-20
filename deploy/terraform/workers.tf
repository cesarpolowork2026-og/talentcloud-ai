# Workers de colas y programador: VMs con Container-Optimized OS en un grupo administrado (MIG), con la misma imagen
# que la web. Sin IP pública; los secretos se leen de Secret Manager al arrancar, con la identidad de la VM. Sus
# registros (JSON) los recoge el agente de registro de COS (google-logging-enabled).
#   talentcloud-cola     -> queue:work ia,default   (IA, documentos, matching)
#   talentcloud-avisos   -> queue:work default      (avisos y correos, sin esperar a la IA)
#   talentcloud-programa -> schedule:work           (tareas con onOneServer: no se repiten aunque haya más VMs)

locals {
  archivo_entorno = join("\n", [for clave, valor in local.entorno_laravel : "${clave}=${valor}"])

  registro_docker = "${var.region}-docker.pkg.dev"

  procesos_worker = {
    "talentcloud-cola"     = "php artisan queue:work --queue=ia,default --sleep=3 --max-time=3600 --memory=200"
    "talentcloud-avisos"   = "php artisan queue:work --queue=default --sleep=3 --max-time=3600 --memory=150"
    "talentcloud-programa" = "php artisan schedule:work"
  }

  unidades_worker = join("\n", [for nombre, comando in local.procesos_worker : <<-UNIDAD
    - path: /etc/systemd/system/${nombre}.service
      permissions: "0644"
      content: |
        [Unit]
        Description=${nombre}
        After=talentcloud-preparar.service
        Requires=talentcloud-preparar.service

        [Service]
        Environment=HOME=/home/talentcloud
        ExecStartPre=-/usr/bin/docker rm -f ${nombre}
        ExecStart=/usr/bin/docker run --rm --name ${nombre} --env-file /etc/talentcloud/app.env ${var.imagenes.app} ${comando}
        ExecStop=/usr/bin/docker stop -t 60 ${nombre}
        Restart=always
        RestartSec=5
  UNIDAD
  ])

  cloud_init_workers = <<-EOT
    #cloud-config
    write_files:
    - path: /etc/talentcloud/entorno.base
      permissions: "0600"
      content: |
        ${indent(4, local.archivo_entorno)}
    - path: /etc/talentcloud/secretos.lista
      permissions: "0600"
      content: |
        ${indent(4, join("\n", [for variable, secreto in local.secretos_laravel : "${variable}=${secreto}"]))}
    - path: /etc/talentcloud/preparar.sh
      permissions: "0700"
      content: |
        #!/bin/bash
        # Arma /etc/talentcloud/app.env: las variables sin secretos + cada secreto leído de Secret Manager con la
        # identidad de esta VM (servidor de metadatos). Nada se escribe en el disco persistente.
        set -euo pipefail
        META=http://metadata.google.internal/computeMetadata/v1
        TOKEN=$(curl -sf -H "Metadata-Flavor: Google" $META/instance/service-accounts/default/token | sed -E 's/.*"access_token":"([^"]+)".*/\1/')
        cp /etc/talentcloud/entorno.base /etc/talentcloud/app.env.nuevo
        while IFS='=' read -r variable secreto; do
          [ -z "$variable" ] && continue
          valor=$(curl -sf -H "Authorization: Bearer $TOKEN" \
            "https://secretmanager.googleapis.com/v1/projects/${var.proyecto}/secrets/$secreto/versions/latest:access" \
            | tr -d '\n' | sed -E 's/.*"data": *"([^"]+)".*/\1/' | base64 -d)
          printf '%s=%s\n' "$variable" "$valor" >> /etc/talentcloud/app.env.nuevo
        done < /etc/talentcloud/secretos.lista
        chmod 600 /etc/talentcloud/app.env.nuevo
        mv /etc/talentcloud/app.env.nuevo /etc/talentcloud/app.env
        mkdir -p /home/talentcloud
        HOME=/home/talentcloud /usr/bin/docker-credential-gcr configure-docker --registries ${local.registro_docker}
        HOME=/home/talentcloud /usr/bin/docker pull ${var.imagenes.app}
    - path: /etc/systemd/system/talentcloud-preparar.service
      permissions: "0644"
      content: |
        [Unit]
        Description=Prepara el entorno y la imagen de TalentCloud
        Wants=network-online.target docker.service
        After=network-online.target docker.service

        [Service]
        Type=oneshot
        RemainAfterExit=true
        ExecStart=/etc/talentcloud/preparar.sh
        Restart=on-failure
        RestartSec=10
    ${indent(0, local.unidades_worker)}
    runcmd:
    - systemctl daemon-reload
    - systemctl start talentcloud-preparar.service
    - systemctl start ${join(" ", keys(local.procesos_worker))}
  EOT
}

resource "google_compute_instance_template" "workers" {
  count        = local.hay_app ? 1 : 0
  name_prefix  = "talentcloud-workers-"
  machine_type = "e2-small"
  region       = var.region
  tags         = ["talentcloud-workers"]

  labels = {
    servicio   = "workers"
    componente = "aplicacion"
  }

  disk {
    source_image = "projects/cos-cloud/global/images/family/cos-stable"
    disk_size_gb = 20
    disk_type    = "pd-balanced"
    auto_delete  = true
    boot         = true
  }

  network_interface {
    subnetwork = google_compute_subnetwork.principal.id
    # Sin access_config: sin IP pública (sale por Cloud NAT).
  }

  service_account {
    email  = google_service_account.cuentas["workers"].email
    scopes = ["cloud-platform"]
  }

  shielded_instance_config {
    enable_secure_boot          = true
    enable_vtpm                 = true
    enable_integrity_monitoring = true
  }

  metadata = {
    user-data                 = local.cloud_init_workers
    google-logging-enabled    = "true"
    google-monitoring-enabled = "true"
    enable-oslogin            = "TRUE"
  }

  lifecycle {
    create_before_destroy = true
  }
}

resource "google_compute_instance_group_manager" "workers" {
  count              = local.hay_app ? 1 : 0
  name               = "talentcloud-workers"
  zone               = var.zona
  base_instance_name = "talentcloud-worker"
  target_size        = 1

  version {
    instance_template = google_compute_instance_template.workers[0].id
  }

  # Una plantilla nueva (imagen nueva) reemplaza las VMs de a una: primero crea la nueva, luego borra la vieja.
  update_policy {
    type                  = "PROACTIVE"
    minimal_action        = "REPLACE"
    max_surge_fixed       = 1
    max_unavailable_fixed = 0
  }
}
