//! `POST /api/v1/standby/…`: standby copies of websites on a second dPanel
//! (`crate::standby`). `source/*` runs on the main server, `copy/*` on the
//! standby; the two panels pass the answers to each other.

use std::sync::Arc;

use axum::{
    Router,
    extract::{Json, Path, State},
    http::HeaderMap,
    response::{IntoResponse, Response},
    routing::post,
};
use serde::Deserialize;
use serde_json::{Value, json};

use crate::{
    api::{ApiResponse, ApiState, check_token},
    platform::{Os, Profile},
    standby::{Database, Store, config, copy, source, sql::Server, worker},
};

pub(crate) fn routes() -> Router<Arc<ApiState>> {
    Router::new()
        .route("/api/v1/standby/source/{action}", post(source_handle))
        .route("/api/v1/standby/copy/{action}", post(copy_handle))
}

#[derive(Deserialize, Default)]
#[serde(default)]
struct SourceRequest {
    id: String,
    site_owner: String,
    public_key: String,
    databases: Vec<Database>,
}

async fn source_handle(State(state): State<Arc<ApiState>>, headers: HeaderMap, Path(action): Path<String>, Json(request): Json<SourceRequest>) -> Response {
    answer(&state, &headers, move || run_source(&action, &request)).await
}

async fn copy_handle(State(state): State<Arc<ApiState>>, headers: HeaderMap, Path(action): Path<String>, Json(request): Json<Value>) -> Response {
    answer(&state, &headers, move || run_copy(&action, request)).await
}

async fn answer(state: &ApiState, headers: &HeaderMap, work: impl FnOnce() -> Result<Value, String> + Send + 'static) -> Response {
    if let Err(error) = check_token(state, headers) {
        return error.into_response();
    }
    let platform = crate::platform::current();
    if platform.os() != Os::Linux || platform.profile() != Profile::Server {
        return ApiResponse::error("Standby copies need a Linux server.").into_response();
    }
    match tokio::task::spawn_blocking(work).await.unwrap_or_else(|error| Err(format!("The standby task failed: {error}"))) {
        Ok(data) => ApiResponse::ok_data("Done.", data).into_response(),
        Err(error) => ApiResponse::error(&error).into_response(),
    }
}

fn run_source(action: &str, request: &SourceRequest) -> Result<Value, String> {
    let (store, server) = (Store::system(), Server::local());
    match action {
        "check" => Ok(source::check(&server)),
        "binlog" => config::enable_binlog(&store, &server).map(|_| json!({})),
        "grant" => source::grant(&store, &server, &request.id, &request.site_owner, &request.public_key, &request.databases),
        "revoke" => source::revoke(&store, &server, &request.id).map(|_| json!({})),
        "fence" => source::fence(&store, &server, &request.id).map(|_| json!({})),
        "unfence" => source::unfence(&store, &server, &request.id).map(|_| json!({})),
        _ => Err("Unknown standby action.".into()),
    }
}

fn run_copy(action: &str, request: Value) -> Result<Value, String> {
    let (store, server) = (Store::system(), Server::local());
    if action == "start" {
        let request: copy::Start = serde_json::from_value(request).map_err(|error| format!("Invalid request: {error}"))?;
        let runtime = worker::runtime(&request.id);
        // A copy made anew gets a new tunnel, with the new access.
        copy::close_tunnel(&runtime);
        *crate::standby::lock(&runtime.retry_after) = None;
        return copy::start(&store, request).map(|_| json!({}));
    }
    let id = request["id"].as_str().unwrap_or_default();
    match action {
        "key" => copy::make_key(&store, id).map(|key| json!({ "public_key": key })),
        "accounts" => {
            let databases: Vec<Database> = serde_json::from_value(request["databases"].clone()).map_err(|error| format!("Invalid request: {error}"))?;
            copy::accounts(&store, &server, id, &databases).map(|_| json!({}))
        }
        "status" => copy::status(&store, &server, id),
        "promote" => copy::request_promotion(&store, id, request["force"].as_bool().unwrap_or(false)).map(|_| json!({})),
        "remove" => {
            copy::remove(&store, &server, id, &worker::runtime(id))?;
            worker::forget(id);
            Ok(json!({}))
        }
        _ => Err("Unknown standby action.".into()),
    }
}
