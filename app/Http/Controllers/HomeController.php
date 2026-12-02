<?php
namespace App\Http\Controllers;
use App\Models\Project;
use App\Models\Teaser;
use App\Http\Controllers\BaseController;
use Illuminate\Http\Request;

class HomeController extends BaseController
{
  protected $viewPath = 'pages.home.';

  public function __construct()
  {
    parent::__construct();
  }

  /**
   * Show the homepage
   *
   * @return \Illuminate\Http\Response
   */

  public function index()
  {
    return view($this->viewPath . 'index',
      [
        'coverProject'=> $this->getCoverProject(),
        'teasers' => $this->getTeasers(),
      ]
    );
  }

  private function getCoverProject()
  {
    // Get a random project by scope 'landing', the image must have an image with 'cover'
    $projects = Project::landing()->with('states', 'categories')->get();

    // Filter out projects without a cover image
    $projects = $projects->filter(function ($project) {
      return $project->coverImage !== null;
    });

    // Select a random project from the collection
    if ($projects->count() > 0)
    {
      return $projects->random();
    }
    return NULL;
  }

  private function getTeasers()
  {
    // Only teasers whose article or project is published too (and not deleted)
    $query = Teaser::publish()->with('image', 'project', 'article.publishedImage')->where('type', 'home')
      ->where(fn($q) => $q->whereNull('article_id')->orWhereHas('article', fn($a) => $a->where('publish', 1)))
      ->where(fn($q) => $q->whereNull('project_id')->orWhereHas('project', fn($p) => $p->where('publish', 1)));
    $items = $query->orderBy('position')->get();
    $data = [];
    foreach($items as $item)
    {
      if ($item->column == 0)
      {
        $data[0][] = $item;
      }
      if ($item->column == 1)
      {
        $data[1][] = $item;
      }
      if ($item->column == 2)
      {
        $data[2][] = $item;
      }
    }
    ksort($data);
    return $data;
  }
}
