const mix = require("laravel-mix");
const ASSET_PATH = process.env.ASSET_URL || "/";
// const path =require('path');
//webpack.mix.js
mix.setPublicPath("public");

mix.webpackConfig({
    resolve: {
        extensions: [".js", ".vue", ".ts", ".json"],
        alias: {
            "@": __dirname + "/resources/js"
        }
    },
    output: {
        chunkFilename: "js/[name].[chunkhash:8].js",
        path: __dirname + "/public"
        // publicPath:'public/'  //or use ASSET_PATH
    }
});

/* Prevent mix rendering loop incase if url error */
mix.options({
    processCssUrls: false
});
/*
 |--------------------------------------------------------------------------
 | Mix Asset Management
 |--------------------------------------------------------------------------
 |
 | Mix provides a clean, fluent API for defining some Webpack build steps
 | for your Laravel application. By default, we are compiling the Sass
 | file for the application as well as bundling up all the JS files.
 |
 */
// appA.js is the lightweight bundle (bootstrap/jQuery) used by the public landing page
mix.js("resources/js/app.js", "public/js")
    .js("resources/js/appA.js", "public/js")
    .sass("resources/sass/app.scss", "public/css");

mix.sass("resources/sass/lite-green.scss", "public/css");
mix.sass("resources/sass/print.scss", "public/css");
module.exports = {
    mode: "production"
};
