# Laboratorio de Kubernetes (GKE Autopilot)

Laboratorio de la Unidad II: el microservicio de documentos (MS1) en un clúster de Kubernetes, con la **misma imagen** `2.0.0` de Artifact Registry que usa Cloud Run. Es una práctica con un servicio: la aplicación no se migra a Kubernetes. El clúster se crea, se hacen las pruebas, se toman las capturas y **se borra el mismo día**.

Manifiestos en [`k8s/`](k8s/):

| Archivo | Qué crea |
| --- | --- |
| `namespace.yaml` | El espacio `talentcloud-lab`, donde vive todo |
| `configmap.yaml` | La configuración no secreta (`DOCUMENTOS_ENTORNO=production`, `DOCUMENTOS_MAX_KB=5120`) |
| `deployment.yaml` | 2 réplicas, sondas `/health` de disponibilidad y de vida, recursos (pide 100m y 128Mi; tope 500m y 256Mi) y ejecución sin privilegios |
| `service.yaml` | Un `LoadBalancer` público: puerto 80 → 8080 de las réplicas listas |
| `ejemplos/secret.example.yaml` | Solo la **forma** del secreto. No se aplica: el real se crea con una clave aleatoria (paso 3) y nunca se versiona |

**Seguridad del pod:** usuario 10001 (no root), disco de solo lectura (el CV se lee en memoria), sin capacidades de Linux, sin escalar privilegios, perfil seccomp por defecto y sin token de la API de Kubernetes. El acceso lo controla la clave `X-Api-Key`, igual que en Cloud Run.

## Costo y precauciones

- GKE Autopilot cobra por lo que piden los pods, no por máquinas: 3 réplicas = 0,3 vCPU y 384 MiB, unos USD 0,02 por hora. La IP pública del balanceador, unos USD 0,03 por hora. La tarifa de gestión del clúster (USD 0,10 por hora) la cubre la capa gratuita de GKE (un clúster por cuenta de facturación).
- Un laboratorio de 2 a 3 horas cuesta **menos de USD 0,20**. Olvidarlo encendido, alrededor de USD 1 por día: por eso el último paso es borrarlo y comprobarlo.
- El proyecto tiene una alerta de presupuesto (S/ 40 al mes, sin descontar créditos).

## Antes de empezar (una vez por equipo)

- Google Cloud SDK con sesión en una cuenta con permisos sobre el proyecto (`gcloud auth login`).
- `kubectl` y el complemento de GKE: `gcloud components install kubectl gke-gcloud-auth-plugin`.
  En Windows, si pide `copy-bundled-python`, ejecutar antes `gcloud components copy-bundled-python` y poner la ruta que imprime en `CLOUDSDK_PYTHON`. Si Docker Desktop instaló otro `kubectl`, comprobar con `kubectl version --client` que se usa el de Google Cloud SDK.
- La guía usa bash (Git Bash en Windows) y estas variables:

```bash
P=moonlit-cistern-510915-s2
gcloud config set project $P
```

## Pasos

### 1. Cuenta de los nodos (una vez)

Los nodos usarían por defecto la cuenta de Compute Engine, que tiene el rol Editor sobre todo el proyecto. Se les da una propia, con solo lo que necesitan: escribir registros y métricas y **leer** el repositorio de imágenes.

```bash
gcloud services enable container.googleapis.com
gcloud iam service-accounts create nodos-gke-lab --display-name="Nodos del laboratorio de GKE"
gcloud projects add-iam-policy-binding $P \
  --member="serviceAccount:nodos-gke-lab@$P.iam.gserviceaccount.com" --role=roles/container.defaultNodeServiceAccount
gcloud artifacts repositories add-iam-policy-binding talentcloud --location=us-east4 \
  --member="serviceAccount:nodos-gke-lab@$P.iam.gserviceaccount.com" --role=roles/artifactregistry.reader
```

### 2. Crear el clúster (8 a 10 minutos)

```bash
gcloud container clusters create-auto talentcloud-lab --region=us-east4 \
  --service-account=nodos-gke-lab@$P.iam.gserviceaccount.com
gcloud container clusters get-credentials talentcloud-lab --region=us-east4
kubectl get nodes
```

### 3. Configuración y secreto

```bash
kubectl apply --dry-run=client -f deploy/k8s/      # comprobar antes de aplicar
kubectl apply -f deploy/k8s/namespace.yaml -f deploy/k8s/configmap.yaml

CLAVE=$(openssl rand -base64 32 | tr -d '=\n/+')   # clave solo para el laboratorio
kubectl -n talentcloud-lab create secret generic documentos-api-key --from-literal=DOCUMENTOS_API_KEY="$CLAVE"
```

### 4. Desplegar · **captura EV-12**

```bash
kubectl apply -f deploy/k8s/deployment.yaml -f deploy/k8s/service.yaml
kubectl -n talentcloud-lab rollout status deploy/documentos
kubectl -n talentcloud-lab get svc documentos -w      # esperar EXTERNAL-IP (1 a 2 minutos), Ctrl+C
kubectl -n talentcloud-lab get pods,deploy,svc -o wide
```

**EV-12:** la salida del último comando: 2 pods `Running` y `1/1`, el deployment `2/2` con la imagen `…/documentos:2.0.0` y el servicio `LoadBalancer` con su IP externa.

La primera vez Autopilot crea los nodos al ver los pods: pueden quedar `Pending` uno o dos minutos. Es normal.

### 5. Probar el servicio · **captura EV-13**

```bash
IP=$(kubectl -n talentcloud-lab get svc documentos -o jsonpath='{.status.loadBalancer.ingress[0].ip}')
curl -s http://$IP/health
curl -s -o /dev/null -w "%{http_code}\n" -X POST --data "" http://$IP/documentos/extraer         # 401
curl -s -H "X-Api-Key: $CLAVE" -F "archivo=@docs/api/archivos/cv-ejemplo.pdf" http://$IP/documentos/extraer
```

**EV-13:** la respuesta de `/health`, el 401 sin clave y el JSON con el texto del CV de ejemplo («Rosa Quintana Paredes…»).

El laboratorio usa http (sin certificado) porque es temporal; el tráfico real va por Cloud Run, con https.

### 6. Autorreparación · **captura EV-14**

```bash
kubectl -n talentcloud-lab get pods
kubectl -n talentcloud-lab delete pod <nombre-de-uno-de-los-pods> --wait=false
kubectl -n talentcloud-lab get pods -w                 # Ctrl+C cuando haya otra vez 2 en Running
```

**EV-14:** el pod borrado en `Terminating` y uno nuevo (otro nombre, `AGE` de segundos) que pasa a `Running`. El deployment mantiene siempre 2 réplicas; mientras tanto la otra sigue atendiendo (se puede repetir el `curl` del paso 5).

### 7. Escalar · **captura EV-15**

```bash
kubectl -n talentcloud-lab scale deploy/documentos --replicas=3
kubectl -n talentcloud-lab rollout status deploy/documentos
kubectl -n talentcloud-lab get pods -o wide
```

**EV-15:** 3 pods `Running` y el deployment en `3/3`. El servicio reparte entre los tres sin cambiar de IP.

Opcional, para mostrar la seguridad del pod:

```bash
kubectl -n talentcloud-lab exec deploy/documentos -- sh -c 'id; touch /prueba'
# uid=10001(talentcloud) … touch: cannot touch '/prueba': Read-only file system
```

### 8. Borrar todo (el mismo día)

```bash
kubectl delete namespace talentcloud-lab               # quita el balanceador y su IP
gcloud container clusters delete talentcloud-lab --region=us-east4 --quiet
gcloud container clusters list                         # debe salir vacío
gcloud compute forwarding-rules list                   # debe salir vacío (ninguna IP cobrando)
unset CLAVE
```

La cuenta `nodos-gke-lab` y sus permisos no cuestan nada y pueden quedarse para repetir el laboratorio; para quitarla: `gcloud iam service-accounts delete nodos-gke-lab@$P.iam.gserviceaccount.com`.

## Ensayo en local, sin costo (kind)

Los mismos manifiestos se probaron el 29-11-2026 en [kind](https://kind.sigs.k8s.io/) (Kubernetes dentro de Docker), que sirve también de alternativa si no hubiera crédito:

```bash
kind create cluster --name talentcloud-lab
kind load docker-image us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud/documentos:2.0.0 --name talentcloud-lab
# pasos 3, 4, 6 y 7 iguales; en kind el LoadBalancer queda <pending>, así que para el paso 5:
kubectl -n talentcloud-lab port-forward svc/documentos 18081:80     # y usar http://127.0.0.1:18081
kind delete cluster --name talentcloud-lab
```

(La imagen se carga a mano porque kind no tiene permiso para leer Artifact Registry; con `imagePullPolicy: IfNotPresent` usa la cargada.)

Resultado: las 2 réplicas listas en unos 7 s; `/health` 200, 401 sin clave y 200 con el PDF; tras borrar un pod, uno nuevo `Running` en menos de 8 s; escalado a 3 en 7 s; dentro del pod, `uid=10001` y `Read-only file system`. Cada réplica usa unos 53 MiB.

`kubeconform -strict -kubernetes-version 1.33.0 deploy/k8s deploy/k8s/ejemplos` valida los manifiestos contra los esquemas oficiales sin necesidad de un clúster.
