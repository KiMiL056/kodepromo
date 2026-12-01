pipeline {
    agent any

    environment {
        PATH = "C:\\Users\\asus\\AppData\\Local\\Programs\\DockerDesktop\\resources\\bin;${env.PATH}"
        REPO_URL = 'https://github.com/KiMiL056/kodepromo.git'
        BRANCH_NAME = 'feat/phase4-docker'
        GIT_CRED_ID = 'github-kodepromo-credentials'
        DOCKER_CRED_ID = 'dockerhub-credentials'
        DOCKER_USER = 'ahmadnurabid'
    }

    stages {
        stage('Checkout') {
            steps {
                git branch: "${BRANCH_NAME}",
                    credentialsId: "${GIT_CRED_ID}",
                    url: "${REPO_URL}"
            }
        }

        stage('Build Docker Images') {
            steps {
                bat """
                    docker --version
                    docker build --target runtime -t ${DOCKER_USER}/kodepromo-api:${BUILD_NUMBER} -t ${DOCKER_USER}/kodepromo-api:latest ./api
                    docker build -t ${DOCKER_USER}/kodepromo-demo:${BUILD_NUMBER} -t ${DOCKER_USER}/kodepromo-demo:latest ./ecommerce-demo
                """
            }
        }

        stage('Push to Docker Hub') {
            steps {
                withCredentials([usernamePassword(credentialsId: "${DOCKER_CRED_ID}", usernameVariable: 'DH_USER', passwordVariable: 'DH_PASS')]) {
                    bat """
                        echo %DH_PASS%| docker login -u %DH_USER% --password-stdin
                        docker push ${DOCKER_USER}/kodepromo-api:${BUILD_NUMBER}
                        docker push ${DOCKER_USER}/kodepromo-api:latest
                        docker push ${DOCKER_USER}/kodepromo-demo:${BUILD_NUMBER}
                        docker push ${DOCKER_USER}/kodepromo-demo:latest
                        docker logout
                    """
                }
            }
        }
    }

    post {
        always {
            bat 'docker logout || exit 0'
        }
    }
}