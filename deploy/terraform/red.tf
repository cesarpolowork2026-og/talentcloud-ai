# Red privada: Cloud SQL sin IP pública, workers sin IP pública (salen por Cloud NAT, se administran por IAP) y los
# servicios de Cloud Run salen por la VPC (Direct VPC egress) para llegar a los servicios de entrada interna.

resource "google_compute_network" "talentcloud" {
  name                    = "talentcloud"
  auto_create_subnetworks = false
  depends_on              = [google_project_service.apis]
}

resource "google_compute_subnetwork" "principal" {
  name          = "talentcloud-${var.region}"
  network       = google_compute_network.talentcloud.id
  region        = var.region
  ip_cidr_range = "10.10.0.0/20"

  # Las VMs sin IP pública llegan a las APIs de Google y a los servicios *.run.app de entrada interna.
  private_ip_google_access = true
}

# Rango para los servicios gestionados (Cloud SQL con IP privada).
resource "google_compute_global_address" "servicios_gestionados" {
  name          = "talentcloud-servicios-gestionados"
  purpose       = "VPC_PEERING"
  address_type  = "INTERNAL"
  prefix_length = 20
  network       = google_compute_network.talentcloud.id
}

resource "google_service_networking_connection" "servicios_gestionados" {
  network                 = google_compute_network.talentcloud.id
  service                 = "servicenetworking.googleapis.com"
  reserved_peering_ranges = [google_compute_global_address.servicios_gestionados.name]
}

resource "google_compute_router" "talentcloud" {
  name    = "talentcloud"
  network = google_compute_network.talentcloud.id
  region  = var.region
}

# Salida a internet (Resend, AWS Lambda, Stripe) de lo que no tiene IP pública.
resource "google_compute_router_nat" "talentcloud" {
  name                               = "talentcloud"
  router                             = google_compute_router.talentcloud.name
  region                             = var.region
  nat_ip_allocate_option             = "AUTO_ONLY"
  source_subnetwork_ip_ranges_to_nat = "ALL_SUBNETWORKS_ALL_IP_RANGES"

  log_config {
    enable = true
    filter = "ERRORS_ONLY"
  }
}

# SSH a los workers solo por IAP (sin puertos abiertos a internet).
resource "google_compute_firewall" "iap_ssh" {
  name          = "talentcloud-iap-ssh"
  network       = google_compute_network.talentcloud.id
  direction     = "INGRESS"
  source_ranges = ["35.235.240.0/20"]
  target_tags   = ["talentcloud-workers"]

  allow {
    protocol = "tcp"
    ports    = ["22"]
  }
}
