pipeline {
    agent any

    options {
        timestamps()
        buildDiscarder(logRotator(numToKeepStr: '20'))
        disableConcurrentBuilds()
    }

    environment {
        DOCKERHUB_USER = 'abdieeuh'
        API_IMAGE      = "${DOCKERHUB_USER}/kodepromo-api"
        DEMO_IMAGE     = "${DOCKERHUB_USER}/kodepromo-demo"
        COMPOSE_FILE   = 'docker-compose.yml'
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
                script {
                    env.GIT_SHORT_COMMIT = sh(
                        script: 'git rev-parse --short HEAD',
                        returnStdout: true
                    ).trim()
                }
            }
        }

        stage('Test') {
            steps {
                sh """
                    docker build --target test -t kodepromo-api:test-${BUILD_NUMBER} ./api
                    docker rmi -f kodepromo-api:test-${BUILD_NUMBER} || true
                """
            }
        }

        stage('Build Images') {
            steps {
                sh """
                    docker build \
                        --target runtime \
                        -t ${API_IMAGE}:${BUILD_NUMBER}-${GIT_SHORT_COMMIT} \
                        -t ${API_IMAGE}:latest \
                        ./api

                    docker build \
                        -t ${DEMO_IMAGE}:${BUILD_NUMBER}-${GIT_SHORT_COMMIT} \
                        -t ${DEMO_IMAGE}:latest \
                        ./ecommerce-demo
                """
            }
        }

        stage('Push Images') {
            steps {
                withCredentials([usernamePassword(
                    credentialsId: 'dockerhub-credentials',
                    usernameVariable: 'DH_USER',
                    passwordVariable: 'DH_PASS'
                )]) {
                    sh """
                        echo "\$DH_PASS" | docker login -u "\$DH_USER" --password-stdin
                        docker push ${API_IMAGE}:${BUILD_NUMBER}-${GIT_SHORT_COMMIT}
                        docker push ${API_IMAGE}:latest
                        docker push ${DEMO_IMAGE}:${BUILD_NUMBER}-${GIT_SHORT_COMMIT}
                        docker push ${DEMO_IMAGE}:latest
                    """
                }
            }
        }

        stage('Approval') {
            steps {
                // Sesuaikan submitter dengan user/role penanggung jawab approval K08 bila diperlukan
                input message: "Setujui deployment KodePromo build #${BUILD_NUMBER} (${GIT_SHORT_COMMIT})?",
                      ok: 'Approve & Deploy'
            }
        }

        stage('Deploy') {
            steps {
                sh """
                    export DOCKERHUB_USERNAME=${DOCKERHUB_USER}
                    export IMAGE_TAG=${BUILD_NUMBER}-${GIT_SHORT_COMMIT}
                    docker compose -f ${COMPOSE_FILE} pull
                    docker compose -f ${COMPOSE_FILE} up -d --remove-orphans
                """
            }
        }

        stage('Smoke Test') {
            steps {
                sh """
                    docker compose -f ${COMPOSE_FILE} ps
                    for i in \$(seq 1 15); do
                        if curl -sf http://localhost:8000/health > /dev/null; then
                            echo "Smoke test /health OK"
                            exit 0
                        fi
                        sleep 2
                    done
                    echo "Smoke test /health gagal"
                    exit 1
                """
            }
        }
    }

    post {
        success {
            echo "Pipeline KodePromo build #${BUILD_NUMBER} (${GIT_SHORT_COMMIT}) SUKSES."
        }
        failure {
            echo "Pipeline KodePromo build #${BUILD_NUMBER} GAGAL."
        }
        aborted {
            echo "Pipeline KodePromo build #${BUILD_NUMBER} DI-ABORT / DITOLAK pada tahap approval."
        }
    }
}